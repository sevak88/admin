<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;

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
