<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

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
