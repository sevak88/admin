<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Country;
use Sevak88\Admin\Fields\Locale;
use Sevak88\Admin\Fields\Month;
use Sevak88\Admin\Fields\Rating;
use Sevak88\Admin\Fields\Slider;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Timezone;
use Sevak88\Admin\Fields\Year;
use Sevak88\Admin\Resource;

class VenueResource extends Resource
{
    public static function model(): string
    {
        return Venue::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Country::make('Country')->except(['AQ'])->first(['GE', 'AM']),
            Country::make('Markets')->multiple()->only(['AM', 'GE', 'DE']),
            Timezone::make('Timezone'),
            Locale::make('Language')->add(['pt_BR' => 'Portuguese (Brazil)']),
            Year::make('Opened')->min(1990)->max(2030),
            Rating::make('Rating')->max(6),
            Slider::make('Volume')->max(11)->step(0.5)->suffix(' dB'),
            Month::make('Season')->min('2020-03')->max('2030-10'),
            Month::make('Billed From'),
        ];
    }
}
