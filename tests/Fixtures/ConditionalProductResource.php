<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Condition;
use Sevak88\Admin\Fields\Date;
use Sevak88\Admin\Fields\DateTime;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Textarea;
use Sevak88\Admin\Resource;

/**
 * Fields shown by showWhen() and hideWhen() conditions, including a chain:
 * the description needs a price, which needs the product to be in stock.
 */
class ConditionalProductResource extends Resource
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
            Boolean::make('In Stock'),
            Select::make('Status')->enum(ProductStatus::class),
            Number::make('Price')->showWhen('in_stock', true)->rules(['required']),
            Date::make('Released On')->showWhen('status', ProductStatus::Live)->rules(['required'])->clearWhenHidden(),
            Textarea::make('Description')->showWhenFilled('price'),
            DateTime::make('Available At')
                ->hideWhen(Condition::any(Condition::equals('status', 'draft'), Condition::lessThan('price', 10)))
                ->inlineEditable(),
        ];
    }
}
