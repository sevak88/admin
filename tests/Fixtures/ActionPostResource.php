<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\RecordAction;

/**
 * Posts with one action of every kind. $ran records what the handlers received.
 */
class ActionPostResource extends PostResource
{
    /** @var array<int, string> */
    public static array $ran = [];

    /** @var array<int, Action>|null */
    public static ?array $actions = null;

    public static function uriKey(): string
    {
        return 'action-posts';
    }

    public function actions(): array
    {
        return self::$actions ?? [
            Action::make('Reset views')->icon('refresh-cw')
                ->visibleWhen(fn (Post $post): bool => $post->getAttribute('views') > 0)
                ->handle(function (Post $post): ActionResult {
                    $post->forceFill(['views' => 0])->save();
                    self::$ran[] = "reset-views:{$post->getKey()}";

                    return ActionResult::message('Reset views of '.$post->getAttribute('title'));
                }),
            Action::make('Ping')->ability(RecordAction::View)->handle(function (?Model $post): void {
                self::$ran[] = "ping:{$post?->getKey()}";
            }),
            Action::make('Fail')->ability(RecordAction::View)->handle(fn (): ActionResult => ActionResult::error('It did not work')),
            Action::make('Secret')->ability(RecordAction::View)
                ->canRun(fn (User $user): bool => $user->name === 'editor')
                ->handle(fn (): ActionResult => ActionResult::message('Secret')),
            Action::make('Wipe')->destructive()->handle(fn (): ActionResult => ActionResult::message('Wiped')),
            Action::link('Preview', fn (Post $post): string => "/posts/{$post->getKey()}")->newTab(),
            Action::make('Export')->standalone()->icon('download')
                ->handle(fn () => response()->streamDownload(function (): void {
                    echo "id,title\n";
                }, 'posts.csv', ['Content-Type' => 'text/csv'])),
            Action::make('Open site')->standalone()->handle(fn (): ActionResult => ActionResult::openUrl('https://example.test')),
        ];
    }
}
