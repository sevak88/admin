<?php

namespace WebtopUs\Admin\Fields\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\FieldContext;

/**
 * Narrows the records a relationship field offers and accepts, inside the related resource's query().
 */
trait ScopesOptions
{
    /** @var list<Closure(Builder<Model>): mixed> */
    private array $optionScopes = [];

    private ?Model $editedRecord = null;

    /**
     * Narrow the records people can choose, such as the cities of the chosen country in dependsOn().
     *
     * The scope applies inside the related resource's query(), so it can only
     * narrow it. Calling it again adds another scope.
     *
     * @param  Closure(Builder<Model>): mixed  $scope
     */
    public function scopeOptions(Closure $scope): static
    {
        $this->optionScopes[] = $scope;

        return $this;
    }

    /**
     * Get the records people can choose: the related resource's query() with every scope applied.
     *
     * @return Builder<Model>
     */
    public function optionsQuery(): Builder
    {
        $query = $this->relatedResource()->query();

        foreach ($this->optionScopes as $scope) {
            $query->where(fn (Builder $scoped): mixed => $scope($scoped));
        }

        return $query;
    }

    /**
     * Remember the record being edited for typeRules(), which keeps what it already holds.
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        $this->editedRecord = $record;

        return parent::rulesFor($context, $record);
    }

    /**
     * Get the keys of the related records a record already holds.
     *
     * @return array<int, mixed>
     */
    abstract protected function heldKeys(Model $record): array;

    /**
     * Get the records a save accepts: those people can choose, and those the edited record already holds.
     *
     * A record that left the scope since, such as an archived product, would
     * otherwise block saving every other field. It must still be in the related
     * resource's query(). A field with dependsOn() accepts only what it offers,
     * because a changed value is meant to make its old choices invalid.
     *
     * @return Builder<Model>
     */
    private function acceptedQuery(?Model $record): Builder
    {
        if ($record === null || $this->optionScopes === [] || $this->dependencies() !== []) {
            return $this->optionsQuery();
        }

        $query = $this->relatedResource()->query();
        $relatedKey = $query->getModel()->getQualifiedKeyName();

        return $query->where(function (Builder $accepted) use ($record, $relatedKey): void {
            $accepted->whereIn($relatedKey, $this->heldKeys($record))->orWhere(function (Builder $offered): void {
                foreach ($this->optionScopes as $scope) {
                    $offered->where(fn (Builder $scoped): mixed => $scope($scoped));
                }
            });
        });
    }
}
