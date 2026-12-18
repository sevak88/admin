<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Columns;
use WebtopUs\Admin\Fields\Heading;
use WebtopUs\Admin\Fields\Note;
use WebtopUs\Admin\Fields\Section;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class LaidOutPostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public static function uriKey(): string
    {
        return 'laid-out-posts';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Columns::make([
                Text::make('Title')->rules(['required', 'string'])->sortable(),
                Text::make('Slug')->rules(['required', 'string']),
            ]),
            Note::make("Two\nlines")->tone('warning')->showWhen('title', 'Draft'),
            Tab::make('Content', [
                Section::make('Text', [
                    Heading::make('Writing')->description('Keep it short.'),
                    Text::make('Body')->rules(['required', 'string'])->searchable(),
                    Columns::make([Text::make('Views')->sortable(), Text::make('Draft Token')->hideFromDetail()])->columns(3)->showWhen('slug', 'b'),
                ])->description('What readers see.')->collapsed()->showWhen('title', ['Long', 'Longer']),
            ]),
        ];
    }
}
