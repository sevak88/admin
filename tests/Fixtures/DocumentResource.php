<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\File;
use Sevak88\Admin\Fields\FileManager;
use Sevak88\Admin\Fields\Image;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class DocumentResource extends Resource
{
    public static function model(): string
    {
        return Document::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string']),
            File::make('Attachment')->disk('documents')->directory('attachments')->rules(['required', 'mimes:pdf,txt', 'max:100']),
            Image::make('Cover')->disk('documents')->directory('covers'),
            File::make('Archive')->disk('documents')->keepFiles(),
            FileManager::make('Hero')->disk('documents')->root('media')->images(),
            FileManager::make('Brochure')->disk('documents')->root('media')->rules(['mimes:pdf', 'max:100']),
        ];
    }
}
