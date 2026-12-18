<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Condition;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\DateTime;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Resource;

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
