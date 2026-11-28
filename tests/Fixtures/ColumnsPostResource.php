<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Sevak88\Admin\Fields\Text;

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
