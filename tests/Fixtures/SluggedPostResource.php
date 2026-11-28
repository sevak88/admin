<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Slug;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class SluggedPostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public static function uriKey(): string
    {
        return 'slugged-posts';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    /**
     * Archived posts are hidden, so the tests can check that they still count as taken slugs.
     */
    public function query(): Builder
    {
        return parent::query()->where('is_archived', false);
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required']),
            Slug::make('Slug')->from('title')->unique()->rules(['required', 'max:255']),
        ];
    }
}
