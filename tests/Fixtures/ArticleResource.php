<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\ContentLocales;

class ArticleResource extends Resource
{
    public static function model(): string
    {
        return Article::class;
    }

    public function title(Model $record): string
    {
        return (string) ContentLocales::translate($record, 'title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->translatable()->rules(['required', 'string', 'max:20'])->sortable()->searchable(),
            Textarea::make('Summary')->translatable()->rules(['string']),
        ];
    }
}
