<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/**
 * Products in stock only, to check that a HasMany list reads through the related resource's scope.
 */
class StockedProductResource extends ProductResource
{
    public static function uriKey(): string
    {
        return 'stocked-products';
    }

    public function query(): Builder
    {
        return parent::query()->where('in_stock', true);
    }

    public function searchableAttributes(): array
    {
        return ['name'];
    }
}
