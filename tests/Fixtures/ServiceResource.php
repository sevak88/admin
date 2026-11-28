<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Price;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Time;
use Sevak88\Admin\Resource;

class ServiceResource extends Resource
{
    public static function model(): string
    {
        return Service::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Price::make('Price')->currency('EUR')->min(0)->max(100000)->sortable(),
            Price::make('Fee')->currency('USD')->minorUnits(),
            Time::make('Opens At')->minuteStep(15)->min('06:00')->max('12:00')->sortable(),
            Time::make('Closes At')->withSeconds(),
        ];
    }
}
