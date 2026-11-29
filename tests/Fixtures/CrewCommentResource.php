<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\MorphTo;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class CrewCommentResource extends Resource
{
    public static function model(): string
    {
        return Comment::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('body');
    }

    public function fields(): array
    {
        return [
            Text::make('Body'),
            MorphTo::make('Commentable')->types([CrewResource::class, CategoryResource::class]),
        ];
    }
}
