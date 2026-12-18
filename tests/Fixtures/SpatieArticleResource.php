<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\ContentLocales;

class SpatieArticleResource extends Resource
{
    public static function model(): string
    {
        return SpatieArticle::class;
    }

    public function title(Model $record): string
    {
        return (string) ContentLocales::translate($record, 'title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->translatable()->rules(['required', 'string']),
        ];
    }
}
