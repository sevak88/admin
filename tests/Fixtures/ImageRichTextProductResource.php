<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Text;

/**
 * Products whose description keeps images and step classes, like a recipe's cooking steps.
 */
class ImageRichTextProductResource extends RichTextProductResource
{
    public static function uriKey(): string
    {
        return 'image-rich-products';
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Boolean::make('In Stock'),
            RichText::make('Description')->rules(['required'])->allowImages()
                ->allowAttributes(['h4' => ['class'], 'p' => ['class'], 'img' => ['class', 'data-src']]),
        ];
    }
}
