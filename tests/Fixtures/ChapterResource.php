<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\Resource;

/**
 * Chapters put in order by hand. Hidden chapters are outside the query. $reorder replaces the ordering in a test.
 */
class ChapterResource extends Resource
{
    public static ?Reorder $reorder = null;

    public static function model(): string
    {
        return Chapter::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function query(): Builder
    {
        return parent::query()->where('is_hidden', false);
    }

    public function fields(): array
    {
        return [Text::make('Title')->rules(['required'])->sortable()->searchable()];
    }

    public function reorder(): ?Reorder
    {
        return self::$reorder ?? Reorder::make();
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
