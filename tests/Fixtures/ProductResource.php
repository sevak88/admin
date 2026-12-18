<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\DateTime;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Resource;

class ProductResource extends Resource
{
    public static function model(): string
    {
        return Product::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Textarea::make('Description')->rows(8),
            Number::make('Price')->min(0)->max(1000)->step(0.01),
            Boolean::make('In Stock'),
            Select::make('Status')->options(['draft' => 'Draft', 'live' => 'Live']),
            Date::make('Released On'),
            DateTime::make('Available At'),
            BelongsTo::make('Category')->resource(CategoryResource::class),
        ];
    }
}
