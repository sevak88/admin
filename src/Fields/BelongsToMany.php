<?php

namespace Sevak88\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use LogicException;
use Sevak88\Admin\Fields\Concerns\ScopesOptions;
use Sevak88\Admin\Resource as AdminResource;
use Sevak88\Admin\Support\Trash;
use WeakMap;

class BelongsToMany extends Field implements ChoosesScopedRecords
{
    use ScopesOptions;

    /** @var class-string<AdminResource>|null */
    private ?string $relatedResource = null;

    /**
     * Keys waiting to be synced once the record is saved, by record and attribute.
     *
     * The request builds new field objects for fill() and afterSave(), so the keys are kept per record instead.
     *
     * @var WeakMap<Model, array<string, list<int|string>>>|null
     */
    private static ?WeakMap $pendingKeys = null;

    /**
     * Choices start empty on the create form.
     */
    protected mixed $defaultValue = [];

    public function component(): string
    {
        return 'belongs-to-many';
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
            $this->constrainToRelatedScope($relation);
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
     * Get the keys of the related records the related resource's query allows.
     *
     * @return list<int|string>
     */
    public function resolve(Model $record): array
    {
        return array_values($this->visibleRelated($record)->modelKeys());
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
        $keys = array_values(array_unique(array_filter(
            is_array($value) ? $value : [],
            fn (mixed $key): bool => is_int($key) || is_string($key),
        )));

        $pending = self::pendingKeys()[$record] ?? [];
        $pending[$this->attribute] = $keys;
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

        $relation->sync([...$pending[$this->attribute], ...$hiddenKeys]);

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
        return [
            'array',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_array($value) || $value === []) {
                    return;
                }

                $keys = array_unique($value, SORT_REGULAR);

                foreach ($keys as $key) {
                    if (! is_int($key) && ! is_string($key)) {
                        $fail(__('validation.exists'));

                        return;
                    }
                }

                if ($this->optionsQuery()->whereKey($keys)->count() !== count($keys)) {
                    $fail(__('validation.exists'));
                }
            },
        ];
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
        if ($record->relationLoaded($this->attribute)) {
            /** @var Collection<int, Model> */
            return $record->getRelation($this->attribute);
        }

        $relation = $this->relation($record);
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

        return $relation;
    }

    /**
     * @return WeakMap<Model, array<string, list<int|string>>>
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
