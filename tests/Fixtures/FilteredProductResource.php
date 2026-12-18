<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use WebtopUs\Admin\Filters\BelongsToFilter;
use WebtopUs\Admin\Filters\BooleanFilter;
use WebtopUs\Admin\Filters\DateRangeFilter;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Filters\NumberRangeFilter;
use WebtopUs\Admin\Filters\SelectFilter;

/**
 * Every core filter, a filter with its own query, and one hidden filter.
 */
class FilteredProductResource extends ProductResource
{
    /** @var array<int, Filter> */
    public static array $extraFilters = [];

    public static function uriKey(): string
    {
        return 'filtered-products';
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('Status')->enum(ProductStatus::class),
            BooleanFilter::make('In Stock'),
            NumberRangeFilter::make('Price')->step(0.01),
            DateRangeFilter::make('Released', 'released_on'),
            BelongsToFilter::make('Category')->resource(CategoryResource::class),
            SelectFilter::make('Price Band', 'price_band')
                ->options(['cheap' => 'Under 20', 'premium' => '100 or more'])
                ->query(fn (Builder $query, string $band): Builder => $band === 'cheap'
                    ? $query->where('price', '<', 20)
                    : $query->where('price', '>=', 100)),
            BooleanFilter::make('Secret')->canSee(fn (User $user): bool => $user->isEditor())->query(fn (Builder $query, bool $value) => $query->where('name', 'like', 'Secret%')),
            ...self::$extraFilters,
        ];
    }
}
