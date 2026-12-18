<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Text;

/**
 * A translatable inline-editable column.
 */
class InlineArticleResource extends ArticleResource
{
    public static function uriKey(): string
    {
        return 'inline-articles';
    }

    public function columns(): array
    {
        return [
            Text::make('Title')->translatable()->inlineEditable(),
        ];
    }
}
