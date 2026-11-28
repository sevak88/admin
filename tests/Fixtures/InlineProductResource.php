<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;

/**
 * Inline-editable list columns, written through the fields of ProductResource.
 */
class InlineProductResource extends ProductResource
{
    public static function uriKey(): string
    {
        return 'inline-products';
    }

    public function columns(): array
    {
        return [
            Text::make('Name')->inlineEditable(),
            Number::make('Price')->inlineEditable(),
            Boolean::make('In Stock')->inlineEditable(),
            Select::make('Status')->options(['draft' => 'Draft', 'live' => 'Live'])->inlineEditable(),
            BelongsTo::make('Category')->resource(CategoryResource::class)->inlineEditable(),
            Text::make('Description'),
        ];
    }
}
