<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Ordering\Reorder;
use Sevak88\Admin\Resource;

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
