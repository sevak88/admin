<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Text;

/**
 * Marks a column inline editable that fields() only lists as read-only.
 */
class MisconfiguredInlineResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'misconfigured-posts';
    }

    public function columns(): array
    {
        return [
            Text::make('Title'),
            Text::make('Views')->inlineEditable(),
        ];
    }
}
