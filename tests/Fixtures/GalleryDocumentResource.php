<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Gallery;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class GalleryDocumentResource extends Resource
{
    public static function model(): string
    {
        return Document::class;
    }

    public static function uriKey(): string
    {
        return 'gallery-documents';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string']),
            Gallery::make('Photos')->disk('documents')->directory('photos')->altText()->maxFiles(3)->rules(['max:100']),
            Gallery::make('Papers')->disk('documents')->files()->rules(['mimes:pdf,txt']),
        ];
    }
}
