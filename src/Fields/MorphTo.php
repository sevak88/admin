<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo as MorphToRelation;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * A record of one of several resources, such as a comment on a post or on a category.
 *
 * The value is `{type, id}`, where type is the related resource's URI key, so
 * the browser never sees class names or morph map aliases. The record is
 * chosen through the type's resource, so its scoping limits what can be chosen.
 */
class MorphTo extends Field
{
    /** @var list<class-string<AdminResource>> */
    private array $types = [];

    public function component(): string
    {
        return 'morph-to';
    }

    /**
     * Set the resources a record may belong to, in the order the type dropdown lists them.
     *
     * @param  array<int, class-string<AdminResource>>  $resources
     *
     * @throws InvalidArgumentException When the list is empty.
     */
    public function types(array $resources): static
    {
        if ($resources === []) {
            throw new InvalidArgumentException("The [{$this->attribute}] field needs at least one resource in ->types().");
        }

        $this->types = array_values($resources);

        return $this;
    }

    /**
     * Get the type resources, keyed by URI key.
     *
     * @return array<string, AdminResource>
     *
     * @throws LogicException When no types are set.
     */
    public function typeResources(): array
    {
        if ($this->types === []) {
            throw new LogicException("The [{$this->attribute}] field needs ->types([ExampleResource::class]).");
        }

        $resources = [];

        foreach ($this->types as $type) {
            $resource = app($type);
            $resources[$resource::uriKey()] = $resource;
        }

        return $resources;
    }

    /**
     * Find a type resource by its URI key.
     */
    public function resourceFor(string $type): ?AdminResource
    {
        return $this->typeResources()[$type] ?? null;
    }

    /**
     * Find the type resource of a stored morph type, which may be a class name or a morph map alias.
     */
    public function resourceForMorphType(?string $morphType): ?AdminResource
    {
        if ($morphType === null || $morphType === '') {
            return null;
        }

        $class = Relation::getMorphedModel($morphType) ?? $morphType;

        foreach ($this->typeResources() as $resource) {
            if ($resource::model() === $class || $resource::newModel()->getMorphClass() === $morphType) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * Get the column names on the given model: the morph type column and the key column.
     *
     * @return array{type: string, key: string}
     */
    public function columnsOn(Model $record): array
    {
        $relation = $this->relation($record);

        return ['type' => $relation->getMorphType(), 'key' => $relation->getForeignKeyName()];
    }

    public function relationship(): string
    {
        return $this->attribute;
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
     * `{type, id}`, with a null type when the stored type is not one of types(), or null when nothing is chosen.
     *
     * @return array{type: string|null, id: mixed}|null
     */
    public function resolve(Model $record): ?array
    {
        $relation = $this->relation($record);
        $key = $record->getAttribute($relation->getForeignKeyName());

        if ($key === null) {
            return null;
        }

        $resource = $this->resourceForMorphType($record->getAttribute($relation->getMorphType()));

        return ['type' => $resource === null ? null : $resource::uriKey(), 'id' => $key];
    }

    /**
     * The related record's title, from its own resource.
     */
    public function resolveLabel(Model $record): ?string
    {
        $resource = $this->resourceForMorphType($record->getAttribute($this->relation($record)->getMorphType()));

        if ($resource === null) {
            return null;
        }

        $related = $record->getAttribute($this->attribute);

        return $related instanceof Model ? $resource->title($related) : null;
    }

    /**
     * Point the record at the chosen one, or at none with null, which clears both columns.
     */
    public function fill(Model $record, mixed $value): void
    {
        $relation = $this->relation($record, forWriting: true);
        $resource = is_array($value) && is_string($value['type'] ?? null) ? $this->resourceFor($value['type']) : null;
        $related = $resource?->query()->whereKey($value['id'] ?? null)->first();

        $related === null ? $relation->dissociate() : $relation->associate($related);
    }

    /**
     * The type and the record, as `Post · Hello`, so a spreadsheet shows which kind of record it is.
     */
    public function exportValue(Model $record): ?string
    {
        $value = $this->resolve($record);

        if ($value === null) {
            return null;
        }

        $resource = $value['type'] === null ? null : $this->resourceFor($value['type']);
        $title = $this->resolveLabel($record) ?? (string) $value['id'];

        return $resource === null ? $title : "{$resource->singularLabel()} · {$title}";
    }

    /**
     * `types` lists each type's URI key and singular label, for the type dropdown and the list label.
     */
    public function meta(): array
    {
        return [
            'types' => array_values(array_map(
                fn (AdminResource $resource): array => ['key' => $resource::uriKey(), 'label' => $resource->singularLabel()],
                $this->typeResources(),
            )),
        ];
    }

    /**
     * The value must name one of types(), and a record of that resource's query, so its scoping applies.
     */
    protected function typeRules(): array
    {
        return [
            'array',
            function (string $attribute, mixed $value, Closure $fail): void {
                $resource = is_array($value) && is_string($value['type'] ?? null) ? $this->resourceFor($value['type']) : null;
                $key = is_array($value) ? ($value['id'] ?? null) : null;

                if ($resource === null || ! is_scalar($key) || ! $resource->query()->whereKey($key)->exists()) {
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
     * Options load through a route keyed by the resource's own attribute.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Get the relationship, for its column names and for writing.
     *
     * It is built on a blank copy of the model unless the record is written,
     * because Eloquent creates the stored type's class when it builds the
     * relationship, and a stored type may name a class that no longer exists.
     *
     * @return MorphToRelation<Model, Model>
     *
     * @throws LogicException When the model's method returns another kind of relationship.
     */
    private function relation(Model $record, bool $forWriting = false): MorphToRelation
    {
        $relation = ($forWriting ? $record : $record->newInstance())->{$this->attribute}();

        if (! $relation instanceof MorphToRelation) {
            throw new LogicException("The [{$this->attribute}] method on ".$record::class.' must return a MorphTo relationship.');
        }

        return $relation;
    }
}
