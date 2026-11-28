<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class CategoryResource extends Resource
{
    public static function model(): string
    {
        return Category::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function query(): Builder
    {
        return parent::query()->where('is_hidden', false);
    }

    public function fields(): array
    {
        return [Text::make('Name')->searchable()];
    }
}
