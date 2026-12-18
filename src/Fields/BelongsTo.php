<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use WebtopUs\Admin\Fields\Concerns\ScopesOptions;
use WebtopUs\Admin\Resource as AdminResource;

class BelongsTo extends Field implements ChoosesScopedRecords
{
    use ScopesOptions;

    /** @var class-string<AdminResource>|null */
    private ?string $relatedResource = null;

    public function component(): string
    {
        return 'belongs-to';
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
     * Relationship columns cannot be sorted or searched as plain attributes.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function resolve(Model $record): mixed
    {
        return $record->getAttribute($record->{$this->attribute}()->getForeignKeyName());
    }

    public function resolveLabel(Model $record): ?string
    {
        $related = $record->getAttribute($this->attribute);

        return $related instanceof Model ? $this->relatedResource()->title($related) : null;
    }

    public function fill(Model $record, mixed $value): void
    {
        $relation = $record->{$this->attribute}();

        $value === null ? $relation->dissociate() : $relation->associate($value);
    }

    /**
     * Check through acceptedQuery(), so the related resource's scoping and scopeOptions() also limit what can be chosen.
     */
    protected function typeRules(): array
    {
        $record = $this->editedRecord;

        return [
            function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                if (! is_scalar($value) || ! $this->acceptedQuery($record)->whereKey($value)->exists()) {
                    $fail(__('validation.exists'));
                }
            },
        ];
    }

    /**
     * The stored record, from the foreign key as it was loaded.
     */
    protected function heldKeys(Model $record): array
    {
        $key = $record->getOriginal($record->{$this->attribute}()->getForeignKeyName());

        return $key === null ? [] : [$key];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Related options load through a route keyed by the resource's own attribute.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }
}
