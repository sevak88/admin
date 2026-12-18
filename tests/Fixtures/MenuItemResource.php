<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Filters\SelectFilter;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\Resource;

/**
 * Menu items nested by parent_id and put in order by hand. Hidden items are outside the query. $reorder and $perPage replace the ordering and page size in a test.
 */
class MenuItemResource extends Resource
{
    public static ?Reorder $reorder = null;

    public static int $perPage = 25;

    public static function model(): string
    {
        return MenuItem::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function perPage(): int
    {
        return self::$perPage;
    }

    public function query(): Builder
    {
        return parent::query()->where('is_hidden', false);
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required'])->sortable()->searchable(),
            BelongsTo::make('Parent')->resource(self::class)->inlineEditable(),
        ];
    }

    public function filters(): array
    {
        return [SelectFilter::make('Title')->options(['Home' => 'Home'])];
    }

    public function reorder(): ?Reorder
    {
        return self::$reorder ?? Reorder::make()->nested();
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
