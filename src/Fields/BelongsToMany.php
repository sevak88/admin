<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use LogicException;
use WeakMap;
use WebtopUs\Admin\Fields\Concerns\HasPivotFields;
use WebtopUs\Admin\Fields\Concerns\ScopesOptions;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\Trash;

/**
 * Several related records through a pivot table, chosen from the related resource.
 *
 * The method may return a BelongsToMany, MorphToMany or MorphedByMany
 * relationship, so polymorphic tags are edited the same way.
 */
class BelongsToMany extends Field implements ChoosesScopedRecords
{
    use HasPivotFields;
    use ScopesOptions;

    /** @var class-string<AdminResource>|null */
    private ?string $relatedResource = null;

    /**
     * Keys waiting to be synced once the record is saved, with their submitted pivot values, by record and attribute.
     *
     * The request builds new field objects for fill() and afterSave(), so they are kept per record instead.
     *
     * @var WeakMap<Model, array<string, array<int|string, array<array-key, mixed>>>>|null
     */
    private static ?WeakMap $pendingKeys = null;

    /**
     * Choices start empty on the create form.
     */
    protected mixed $defaultValue = [];

    public function component(): string
    {
        return $this->hasPivotFields() ? 'belongs-to-many-pivot' : 'belongs-to-many';
    }

    public function meta(): array
    {
        if (! $this->hasPivotFields()) {
            return [];
        }

        return [
            'pivot_fields' => array_map(fn (Field $field): array => $field->toDefinition(), $this->pivotFields),
            'related_label' => mb_strtolower($this->relatedResource()->singularLabel()),
            'owns_item_errors' => true,
        ];
    }

    /**
     * Check the pivot fields against the relationship's keys.
     *
     * @internal
     */
    public function forResource(AdminResource $resource): static
    {
        if ($this->hasPivotFields()) {
            $this->refusePivotKeys($this->relation($resource::newModel()));
        }

        return $this;
    }

    /**
     * Set the resource for the related model. The attribute is the relationship name.
     *
     * @param  class-string<AdminResource>  $relatedResource
     */
    public function resource(string $relatedResource): static
    {
        $this->relatedResource = $relatedResource;

        return $this;
    }

    public function relatedResource(): AdminResource
    {
        if ($this->relatedResource === null) {
            throw new LogicException("The [{$this->attribute}] field needs ->resource(ExampleResource::class).");
        }

        return app($this->relatedResource);
    }

    public function relationship(): string
    {
        return $this->attribute;
    }

    /**
     * Lists load only the related records the related resource's query allows, so scoped-out titles never show.
     */
    public function relationshipConstraint(): Closure
    {
        return function (BelongsToManyRelation $relation): void {
            $this->constrainToRelatedScope($relation->withPivot($this->pivotAttributes()));
        };
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * Get the keys of the related records the related resource's query allows, or with pivot fields their {id, pivot} rows.
     *
     * @return list<mixed>
     */
    public function resolve(Model $record): array
    {
        $related = $this->visibleRelated($record);

        if (! $this->hasPivotFields()) {
            return array_values($related->modelKeys());
        }

        $accessor = $this->relation($record)->getPivotAccessor();
        $rows = [];

        foreach ($related as $model) {
            $rows[] = ['id' => $model->getKey(), 'pivot' => $this->resolvePivot($this->pivotOf($model, $accessor))];
        }

        return $rows;
    }

    /**
     * Get the title of each related record, keyed by its key.
     *
     * @return array<array-key, string>
     */
    public function resolveLabel(Model $record): array
    {
        $related = $this->relatedResource();
        $titles = [];

        foreach ($this->visibleRelated($record) as $model) {
            $titles[$model->getKey()] = (string) $related->title($model);
        }

        return $titles;
    }

    /**
     * Keep the chosen keys until afterSave(), because a new record has no key to attach to yet.
     */
    public function fill(Model $record, mixed $value): void
    {
        $chosen = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $key = $this->keyOf($item);

            if ($key !== null) {
                $chosen[$key] = is_array($item) && is_array($item['pivot'] ?? null) ? $item['pivot'] : [];
            }
        }

        $pending = self::pendingKeys()[$record] ?? [];
        $pending[$this->attribute] = $chosen;
        self::pendingKeys()[$record] = $pending;
    }

    /**
     * Sync the chosen records, keeping attached records the related resource's query hides.
     *
     * The admin could not see or choose those, so removing them would be a silent data loss.
     */
    public function afterSave(Model $record): void
    {
        $pending = self::pendingKeys()[$record] ?? [];

        if (! array_key_exists($this->attribute, $pending)) {
            return;
        }

        $relation = $this->relation($record);
        $relatedKey = $relation->getRelated()->getQualifiedKeyName();

        $attachedKeys = $relation->newPivotQuery()->pluck($relation->getQualifiedRelatedPivotKeyName())->all();
        $visibleKeys = $this->relatedResource()->query()->whereKey($attachedKeys)->pluck($relatedKey)->all();
        $hiddenKeys = array_values(array_diff(array_map('strval', $attachedKeys), array_map('strval', $visibleKeys)));

        $synced = array_fill_keys($hiddenKeys, []);

        foreach ($pending[$this->attribute] as $key => $pivot) {
            $synced[$key] = $this->hasPivotFields() ? $this->pivotValues($relation, $pivot) : [];
        }

        $relation->sync($synced);

        unset($pending[$this->attribute]);
        self::pendingKeys()[$record] = $pending;
        $record->unsetRelation($this->attribute);
    }

    /**
     * Remove the pivot rows of a deleted record, unless it was only soft deleted.
     */
    public function afterDelete(Model $record): void
    {
        if (! Trash::isRestorable($record)) {
            $this->relation($record)->detach();
        }
    }

    /**
     * Check every key through the related resource's query, in one query, so its scoping also limits the choices.
     */
    protected function typeRules(): array
    {
        $record = $this->editedRecord;

        return [
            'array',
            function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (! is_array($value) || $value === []) {
                    return;
                }

                $keys = array_map($this->keyOf(...), $value);

                if (in_array(null, $keys, true)) {
                    $fail(__('validation.exists'));

                    return;
                }

                $keys = array_unique($keys, SORT_REGULAR);

                if ($this->acceptedQuery($record)->whereKey($keys)->count() !== count($keys)) {
                    $fail(__('validation.exists'));
                }
            },
        ];
    }

    /**
     * The attached records.
     */
    protected function heldKeys(Model $record): array
    {
        $relation = $this->relation($record);

        return $relation->newPivotQuery()->pluck($relation->getQualifiedRelatedPivotKeyName())->all();
    }

    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        return [
            ...parent::validationRules($context, $record),
            ...($this->hasPivotFields() ? $this->pivotRules($context, $record) : []),
        ];
    }

    public function validationAttributes(): array
    {
        return [
            ...parent::validationAttributes(),
            ...($this->hasPivotFields() ? $this->pivotValidationAttributes() : []),
        ];
    }

    /**
     * Export the titles joined by commas, each with its pivot values in brackets.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        if (! $this->hasPivotFields()) {
            return parent::exportValue($record);
        }

        $accessor = $this->relation($record)->getPivotAccessor();
        $parts = [];

        foreach ($this->visibleRelated($record) as $model) {
            $pivot = $this->exportPivot($this->pivotOf($model, $accessor));
            $parts[] = $this->relatedResource()->title($model).($pivot === '' ? '' : " ({$pivot})");
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Get the related records the related resource's query allows, using the eager loaded ones on lists.
     *
     * @return Collection<int, Model>
     */
    private function visibleRelated(Model $record): Collection
    {
        $relation = $this->relation($record);

        if ($record->relationLoaded($this->attribute)) {
            /** @var Collection<int, Model> $loaded */
            $loaded = $record->getRelation($this->attribute);

            if (! $this->hasPivotFields() || $this->pivotIsLoaded($loaded, $relation->getPivotAccessor())) {
                return $loaded;
            }
        }

        $this->constrainToRelatedScope($relation);

        /** @var Collection<int, Model> */
        return $relation->get();
    }

    /**
     * @param  BelongsToManyRelation<Model, Model>  $relation
     */
    private function constrainToRelatedScope(BelongsToManyRelation $relation): void
    {
        $relatedKey = $relation->getRelated()->getQualifiedKeyName();

        $relation->whereIn($relatedKey, $this->relatedResource()->query()->select($relatedKey));
    }

    /**
     * @return BelongsToManyRelation<Model, Model>
     */
    private function relation(Model $record): BelongsToManyRelation
    {
        $relation = $record->{$this->attribute}();

        if (! $relation instanceof BelongsToManyRelation) {
            throw new LogicException("The [{$this->attribute}] method on ".$record::class.' must return a BelongsToMany relationship.');
        }

        return $this->hasPivotFields() ? $relation->withPivot($this->pivotAttributes()) : $relation;
    }

    /**
     * Get the key in a submitted item: the item itself, or with pivot fields its id. Null for anything else.
     */
    private function keyOf(mixed $item): int|string|null
    {
        $key = $this->hasPivotFields() ? (is_array($item) ? ($item['id'] ?? null) : null) : $item;

        return is_int($key) || is_string($key) ? $key : null;
    }

    /**
     * @throws LogicException When the related record was loaded without its pivot row.
     */
    private function pivotOf(Model $related, string $accessor): Model
    {
        $pivot = $related->getRelation($accessor);

        return $pivot instanceof Model ? $pivot : throw new LogicException("The [{$this->attribute}] field found no pivot row on ".$related::class.'.');
    }

    /**
     * @return WeakMap<Model, array<string, array<int|string, array<array-key, mixed>>>>
     */
    private static function pendingKeys(): WeakMap
    {
        return self::$pendingKeys ??= new WeakMap;
    }

    /**
     * Related keys are synced to a pivot table, which needs a real record.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Not built yet: the list shows a summary of badges, and saving syncs a pivot table.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }
}
