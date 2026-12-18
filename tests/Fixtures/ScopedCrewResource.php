<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

/**
 * Crews whose categories are offered only while their name does not start with Old.
 */
class ScopedCrewResource extends Resource
{
    public static function model(): string
    {
        return Crew::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        $scope = fn (Builder $query): Builder => $query->where('name', 'not like', 'Old%');

        return [
            Text::make('Name')->rules(['required']),
            BelongsToMany::make('Labels')->resource(CategoryResource::class)->scopeOptions($scope),
            BelongsToMany::make('Categories')->resource(CategoryResource::class)->scopeOptions($scope)->pivotFields([Number::make('Quantity')]),
        ];
    }

    /**
     * The same scope on a BelongsTo field, for products.
     */
    public static function categoryField(): BelongsTo
    {
        return BelongsTo::make('Category')->resource(CategoryResource::class)->scopeOptions(fn (Builder $query): Builder => $query->where('name', 'not like', 'Old%'));
    }
}
