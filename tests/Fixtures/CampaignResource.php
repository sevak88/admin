<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Audit\Audit;
use Sevak88\Admin\Fields\Code;
use Sevak88\Admin\Fields\DateRange;
use Sevak88\Admin\Fields\Icon;
use Sevak88\Admin\Fields\Markdown;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class CampaignResource extends Resource
{
    public static function model(): string
    {
        return Campaign::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Code::make('Snippet')->rows(6)->tabSize(2),
            Code::make('Settings')->json(),
            Code::make('Raw')->json(),
            Markdown::make('Body')->allowImages(),
            Icon::make('Icon')->except(['skull']),
            DateRange::make('Season', 'starts_on')->endsAt('ends_on')->min('2026-01-01')->max('2026-12-31')->sortable(),
            DateRange::make('Doors', 'opens_at')->endsAt('closes_at')->withTime(),
            DateRange::make('Valid', 'valid_from')->endsAt('valid_to')->openEnded(),
        ];
    }

    public function audit(): ?Audit
    {
        return Audit::make();
    }
}
