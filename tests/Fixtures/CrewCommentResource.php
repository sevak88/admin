<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\MorphTo;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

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
