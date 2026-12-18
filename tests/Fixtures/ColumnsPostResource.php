<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Text;

class ColumnsPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'column-posts';
    }

    public function columns(): array
    {
        return [
            Text::make('Views')->sortable(),
            Text::make('Slug')->hideFromIndex(),
            Text::make('Internal Notes')->searchable(),
        ];
    }
}
