<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Columns;
use Sevak88\Admin\Fields\Heading;
use Sevak88\Admin\Fields\Note;
use Sevak88\Admin\Fields\Section;
use Sevak88\Admin\Fields\Tab;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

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
