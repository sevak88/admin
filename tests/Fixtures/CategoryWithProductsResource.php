<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\HasMany;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class CategoryWithProductsResource extends Resource
{
    public static function model(): string
    {
        return Category::class;
    }

    public static function uriKey(): string
    {
        return 'categories-with-products';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required'])->searchable(),
            HasMany::make('Products')->resource(StockedProductResource::class)->perPage(2)->attachable()->detachable(),
            HasMany::make('Accessories')->resource(AccessoryResource::class)->attachable()->detachable(),
        ];
    }
}
