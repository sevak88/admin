<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Tab;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class TabbedPostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public static function uriKey(): string
    {
        return 'tabbed-posts';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string'])->sortable(),
            Text::make('Slug')->rules(['required', 'string'])->hideFromIndex(),
            Tab::make('Content', [
                Text::make('Body')->rules(['required', 'string'])->searchable(),
            ]),
            Tab::make('Search engines', [
                Text::make('Views')->sortable(),
                Text::make('Draft Token')->hideFromDetail()->hideFromIndex(),
            ])->key('seo'),
        ];
    }
}
