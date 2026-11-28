<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;
use Sevak88\Admin\Support\ContentLocales;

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
