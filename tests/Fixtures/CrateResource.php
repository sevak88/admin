<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class CrateResource extends Resource
{
    public static function model(): string
    {
        return Crate::class;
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
