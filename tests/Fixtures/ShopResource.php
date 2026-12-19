<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Address;
use WebtopUs\Admin\Fields\Location;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class ShopResource extends Resource
{
    public static function model(): string
    {
        return Shop::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Address::make('Address')
                ->coordinates('latitude', 'longitude')
                ->parts(['city' => 'city', 'postcode' => 'zip', 'country_code' => 'country'])
                ->countries(['am', 'GE'])
                ->rules(['required'])
                ->searchable()
                ->sortable(),
            Address::make('Billing Address')->autocomplete(false),
            Location::make('Pin', 'pin_lat')->longitude('pin_lng')->search(),
            Location::make('Depot')->json()->center(40.18, 44.51)->zoom(12),
            Location::make('Dock')->json()->provider('google')->rules(['required']),
        ];
    }
}
