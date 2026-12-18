<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class PostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function query(): Builder
    {
        return parent::query()->where('is_archived', false);
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string', 'max:255'])->sortable()->searchable(),
            Text::make('Slug')
                ->rules(fn (?Model $record): array => ['required', Rule::unique('posts', 'slug')->ignore($record)])
                ->hideFromIndex(),
            Text::make('Body')->searchable()->hideFromIndex(),
            Text::make('Views')->readonly()->sortable(),
            Text::make('Draft Token')->hideFromIndex()->hideFromDetail()->help('Used for previews.'),
        ];
    }
}
