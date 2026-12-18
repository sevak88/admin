<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Collection;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Fields\Text;

/**
 * Posts with an audit log, an inline-editable title, a record action, and bulk actions.
 * Set $audit to change the audit, or to null to turn it off. Archived posts are outside its query.
 */
class AuditPostResource extends PostResource
{
    public static ?Audit $audit = null;

    public static bool $usesDefaultAudit = true;

    public static function uriKey(): string
    {
        return 'audit-posts';
    }

    public function audit(): ?Audit
    {
        return self::$usesDefaultAudit ? Audit::make() : self::$audit;
    }

    public function columns(): array
    {
        return [Text::make('Title')->inlineEditable(), Text::make('Views')];
    }

    public function actions(): array
    {
        return [
            Action::make('Reset views')->handle(function (Post $post): void {
                $post->forceFill(['views' => 0])->save();
            }),
            Action::make('Remove')->handle(function (Post $post): void {
                $post->delete();
            }),
        ];
    }

    public function bulkActions(): array
    {
        return [
            BulkAction::make('Shout')->handle(function (Collection $posts): void {
                $posts->each(fn (Post $post): bool => $post->forceFill(['title' => strtoupper($post->title)])->save());
            }),
            BulkAction::delete(),
        ];
    }

    public static function reset(): void
    {
        self::$audit = null;
        self::$usesDefaultAudit = true;
    }
}
