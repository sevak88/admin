<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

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
