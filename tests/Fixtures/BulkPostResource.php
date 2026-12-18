<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\RecordAction;

/**
 * Posts with bulk actions. Posts titled Hidden are outside its query, and $ran records the keys handlers received.
 */
class BulkPostResource extends PostResource
{
    /** @var array<int, array<int, mixed>> */
    public static array $ran = [];

    /** @var array<int, BulkAction>|null */
    public static ?array $bulkActions = null;

    public static function uriKey(): string
    {
        return 'bulk-posts';
    }

    public function query(): Builder
    {
        return parent::query()->where('title', '!=', 'Hidden');
    }

    public function bulkActions(): array
    {
        return self::$bulkActions ?? [
            BulkAction::make('Reset views')->icon('refresh-cw')->confirm()
                ->handle(function (Collection $posts): ActionResult {
                    $posts->each(fn (Post $post): bool => $post->forceFill(['views' => 0])->save());
                    self::$ran[] = $posts->modelKeys();

                    return ActionResult::message("Reset {$posts->count()} posts");
                }),
            BulkAction::make('Count')->ability(RecordAction::View)->handle(function (Collection $posts): void {
                self::$ran[] = $posts->modelKeys();
            }),
            BulkAction::make('Export')->ability(RecordAction::View)
                ->handle(fn (Collection $posts) => response()->streamDownload(function () use ($posts): void {
                    echo implode(',', $posts->modelKeys());
                }, 'posts.csv', ['Content-Type' => 'text/csv'])),
            BulkAction::make('Secret')->ability(RecordAction::View)
                ->canRun(fn (User $user): bool => $user->name === 'editor')
                ->handle(fn (): ActionResult => ActionResult::message('Secret')),
            BulkAction::delete(),
        ];
    }
}
