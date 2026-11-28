<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Date;
use Sevak88\Admin\Fields\DateTime;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Textarea;
use Sevak88\Admin\Resource;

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
