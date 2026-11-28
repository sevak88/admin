<?php

namespace Sevak88\Admin\Fields\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Narrows the records a relationship field offers and accepts, inside the related resource's query().
 */
trait ScopesOptions
{
    /** @var list<Closure(Builder<Model>): mixed> */
    private array $optionScopes = [];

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
}
