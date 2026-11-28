<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Actions\Action;
use Sevak88\Admin\Actions\BulkAction;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Exports\Export;
use Sevak88\Admin\Fields\File;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Filters\Filter;
use Sevak88\Admin\RecordAction;
use Sevak88\Admin\Resource;

/**
 * Soft deleted notes with a file, an audit log, a record action, bulk delete and an optional export.
 * Private notes are outside its query. Set the statics to change it, and call reset() after.
 */
class NoteResource extends Resource
{
    public static bool $softDeletes = true;

    /** @var array<int, Filter> */
    public static array $filters = [];

    /** @var array<int, RecordAction> */
    public static array $denied = [];

    public static bool $exports = false;

    public static function model(): string
    {
        return Note::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('title');
    }

    public function query(): Builder
    {
        return parent::query()->where('is_private', false);
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string'])->searchable()->inlineEditable(),
            File::make('Attachment')->disk('notes')->directory('attachments'),
        ];
    }

    public function filters(): array
    {
        return self::$filters;
    }

    public function softDeletes(): bool
    {
        return self::$softDeletes && parent::softDeletes();
    }

    public function deniedActions(): array
    {
        return self::$denied;
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }

    public function actions(): array
    {
        return [Action::make('Touch')->handle(fn (): null => null)];
    }

    public function export(): ?Export
    {
        return self::$exports ? Export::make() : null;
    }

    public function bulkActions(): array
    {
        return [BulkAction::delete()];
    }

    public static function reset(): void
    {
        self::$softDeletes = true;
        self::$filters = [];
        self::$denied = [];
        self::$exports = false;
    }
}
