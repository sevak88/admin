<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\RichText;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class RichTextProductResource extends Resource
{
    public static function model(): string
    {
        return Product::class;
    }

    public static function uriKey(): string
    {
        return 'rich-products';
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
            RichText::make('Description')->rules(['required']),
        ];
    }
}
