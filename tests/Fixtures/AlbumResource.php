<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Media;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class AlbumResource extends Resource
{
    public static function model(): string
    {
        return Album::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string']),
            Media::make('Cover')->disk('albums')->images()->fromUrl()->preview('thumb')->rules(['max:2048']),
            Media::make('Booklet')->disk('albums'),
        ];
    }
}
