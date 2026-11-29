<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Sevak88\Admin\Actions\Action;
use Sevak88\Admin\Actions\ActionResult;
use Sevak88\Admin\Actions\BulkAction;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Fields\Boolean;
use Sevak88\Admin\Fields\Columns;
use Sevak88\Admin\Fields\Date;
use Sevak88\Admin\Fields\Note;
use Sevak88\Admin\Fields\Number;
use Sevak88\Admin\Fields\Price;
use Sevak88\Admin\Fields\Section;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Textarea;

/**
 * Posts whose actions ask for values. $received records what the handlers got.
 */
class FormActionPostResource extends PostResource
{
    /** @var array<int, mixed> */
    public static array $received = [];

    /** @var array<int, Action>|null */
    public static ?array $actions = null;

    /** @var array<int, BulkAction>|null */
    public static ?array $bulkActions = null;

    public static function uriKey(): string
    {
        return 'form-action-posts';
    }

    public function actions(): array
    {
        return self::$actions ?? [
            Action::make('Refund')
                ->visibleWhen(fn (Post $post): bool => $post->getAttribute('title') !== 'Locked')
                ->fields([
                    Note::make('This cannot be undone.')->tone('warning'),
                    Columns::make([
                        Price::make('Amount')->currency('EUR')->min(0)->rules(['required']),
                        Select::make('Reason')->options(['damaged' => 'Damaged', 'other' => 'Other'])->rules(['required']),
                    ]),
                    Textarea::make('Note')->showWhen('reason', 'other')->rules(['required', 'max:100']),
                    Section::make('More', [Boolean::make('Notify'), Date::make('On')]),
                ])
                ->fillUsing(fn (Post $post): array => ['amount' => $post->getAttribute('views'), 'reason' => 'other', 'on' => Carbon::parse('2026-03-14')])
                ->auditData()
                ->handle(function (Post $post, array $data): ActionResult {
                    self::$received[] = [$post->getKey(), $data];

                    return ActionResult::message("Refunded {$data['amount']}");
                }),
            Action::make('Plain')->handle(function (): void {
                self::$received[] = ['plain', func_num_args()];
            }),
            Action::make('Import')->standalone()
                ->fields([Date::make('From')->rules(['required'])])
                ->fillUsing(fn (): array => ['from' => '2026-01-01'])
                ->handle(function (array $data): void {
                    self::$received[] = [$data];
                }),
        ];
    }

    public function bulkActions(): array
    {
        return self::$bulkActions ?? [
            BulkAction::make('Raise')->confirm('Raise :count?')
                ->fields([Number::make('By')->min(1)->rules(['required'])])
                ->fillUsing(fn (Collection $posts): array => ['by' => $posts->sum('views')])
                ->handle(function (Collection $posts, array $data): void {
                    self::$received[] = [$posts->modelKeys(), $data];
                }),
            BulkAction::delete(),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
