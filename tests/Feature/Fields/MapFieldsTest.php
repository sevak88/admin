<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Address;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Location;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Shop;
use WebtopUs\Admin\Tests\Fixtures\ShopResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Shop::class, OpenPolicy::class);
    Admin::resources([ShopResource::class]);
    actingAs(User::named('editor'), 'admin');
});

/**
 * @param  array<string, mixed>  $attributes
 */
function storeShop(array $attributes = []): TestResponse
{
    return postJson(route('admin.api.records.store', 'shops'), [
        'name' => 'Roastery',
        'address' => ['address' => 'Abovyan 1, Yerevan'],
        'dock' => ['lat' => 1, 'lng' => 2],
        ...$attributes,
    ]);
}

function shopField(string $attribute): Address|Location
{
    $field = (new ShopResource)->field($attribute);

    assert($field instanceof Address || $field instanceof Location);

    return $field;
}

it('stores an address with its point and parts in their own columns', function () {
    storeShop([
        'address' => [
            'address' => '  Abovyan Street 1, 0001 Yerevan, Armenia ',
            'lat' => 40.1811729123,
            'lng' => '44.5136',
            'parts' => ['city' => 'Yerevan', 'postcode' => '0001', 'country_code' => 'AM'],
        ],
    ])->assertCreated();

    $row = DB::table('shops')->sole();

    expect($row->address)->toBe('Abovyan Street 1, 0001 Yerevan, Armenia')
        ->and((float) $row->latitude)->toBe(40.1811729)
        ->and((float) $row->longitude)->toBe(44.5136)
        ->and($row->city)->toBe('Yerevan')
        ->and($row->zip)->toBe('0001')
        ->and($row->country)->toBe('AM');

    getJson(route('admin.api.records.show', ['shops', Shop::sole()]))
        ->assertOk()
        ->assertJsonPath('data.fields.address', [
            'address' => 'Abovyan Street 1, 0001 Yerevan, Armenia',
            'lat' => 40.1811729,
            'lng' => 44.5136,
            'parts' => ['city' => 'Yerevan', 'postcode' => '0001', 'country_code' => 'AM'],
        ]);
});

it('empties every column of an address that is cleared', function () {
    $shop = Shop::create(['name' => 'Old', 'billing_address' => 'Somewhere 5', 'address' => 'Main 1', 'latitude' => 1, 'longitude' => 2, 'city' => 'Gyumri', 'dock' => '{"lat":1,"lng":2}']);

    putJson(route('admin.api.records.update', ['shops', $shop]), [
        'name' => 'Old',
        'address' => ['address' => 'Main 2', 'lat' => null, 'lng' => null, 'parts' => ['city' => null]],
        'billing_address' => null,
        'dock' => ['lat' => 1, 'lng' => 2],
    ])->assertOk();

    expect($shop->refresh()->only(['address', 'latitude', 'longitude', 'city', 'zip', 'billing_address']))
        ->toBe(['address' => 'Main 2', 'latitude' => null, 'longitude' => null, 'city' => null, 'zip' => null, 'billing_address' => null]);
});

it('resolves an empty address as null and keeps only the keys an address declares', function () {
    $shop = Shop::create(['name' => 'Bare', 'billing_address' => 'Somewhere 5']);

    getJson(route('admin.api.records.show', ['shops', $shop]))
        ->assertOk()
        ->assertJsonPath('data.fields.address', null)
        ->assertJsonPath('data.fields.billing_address', ['address' => 'Somewhere 5'])
        ->assertJsonPath('data.fields.pin_lat', null);

    storeShop(['billing_address' => ['address' => 'Here', 'lat' => 1, 'lng' => 2]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('billing_address');
});

it('requires the address text but never the point', function () {
    storeShop(['address' => ['address' => '', 'lat' => 40, 'lng' => 44]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['address.address' => 'The Address field is required.']);

    storeShop(['address' => null])->assertUnprocessable()->assertJsonValidationErrors('address');
    storeShop(['address' => ['address' => 'Typed by hand']])->assertCreated();
});

it('refuses half a point, points off the globe, unknown parts and long text', function (array $address, string $error) {
    storeShop(['address' => ['address' => 'Main 1', ...$address]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($error);
})->with([
    'latitude alone' => [['lat' => 40], 'address.lng'],
    'latitude past the pole' => [['lat' => 91, 'lng' => 44], 'address.lat'],
    'longitude as text' => [['lat' => 40, 'lng' => 'east'], 'address.lng'],
    'an undeclared part' => [['parts' => ['street' => 'Abovyan']], 'address.parts'],
    'a part as a list' => [['parts' => ['city' => ['Yerevan']]], 'address.parts.city'],
    'an unknown key' => [['note' => 'x'], 'address'],
]);

it('applies the host rules to the address text', function () {
    $field = Address::make('Address')->rules(['required', 'max:10']);
    $rules = $field->validationRules(FieldContext::Create);

    expect($rules['address'])->toBe(['required', 'array:address'])
        ->and($rules['address.address'])->toBe(['required', 'string', 'max:255', 'max:10']);
});

it('stores a location in two columns, rounded to 7 decimals', function () {
    storeShop(['pin_lat' => ['lat' => '40.177200123456', 'lng' => -44.5]])->assertCreated();

    $row = DB::table('shops')->sole();

    expect((float) $row->pin_lat)->toBe(40.1772001)->and((float) $row->pin_lng)->toBe(-44.5);

    getJson(route('admin.api.records.show', ['shops', Shop::sole()]))
        ->assertJsonPath('data.fields.pin_lat', ['lat' => 40.1772001, 'lng' => -44.5]);
});

it('stores a location in a JSON column with or without an array cast', function () {
    storeShop(['depot' => ['lat' => 40.1, 'lng' => 44.2], 'dock' => ['lat' => -33.85, 'lng' => 151.2]])->assertCreated();

    $row = DB::table('shops')->sole();

    expect(json_decode($row->depot, true))->toBe(['lat' => 40.1, 'lng' => 44.2])
        ->and(json_decode($row->dock, true))->toBe(['lat' => -33.85, 'lng' => 151.2]);

    getJson(route('admin.api.records.show', ['shops', Shop::sole()]))
        ->assertJsonPath('data.fields.depot', ['lat' => 40.1, 'lng' => 44.2])
        ->assertJsonPath('data.fields.dock', ['lat' => -33.85, 'lng' => 151.2]);
});

it('requires both coordinates of a required location, and refuses half of any other', function () {
    storeShop(['dock' => null])->assertUnprocessable()->assertJsonValidationErrors(['dock', 'dock.lat', 'dock.lng']);
    storeShop(['dock' => ['lat' => 1]])->assertUnprocessable()->assertJsonValidationErrors(['dock.lng' => 'The Dock longitude field is required.']);
    storeShop(['pin_lat' => ['lng' => 4]])->assertUnprocessable()->assertJsonValidationErrors(['pin_lat.lat' => 'The Pin latitude field is required when Pin longitude is present.']);
    storeShop(['pin_lat' => ['lat' => 4, 'lng' => 181]])->assertUnprocessable()->assertJsonValidationErrors('pin_lat.lng');
    storeShop(['pin_lat' => null, 'depot' => null])->assertCreated();
});

it('exports the address text and a location as two numbers', function () {
    $shop = Shop::create(['name' => 'Cafe', 'address' => 'Main 1', 'pin_lat' => 40.5, 'pin_lng' => 44.25, 'dock' => '{"lat":1,"lng":2}']);

    expect(shopField('address')->exportValue($shop))->toBe('Main 1')
        ->and(shopField('pin_lat')->exportValue($shop))->toBe('40.5, 44.25')
        ->and(shopField('depot')->exportValue($shop))->toBeNull();
});

it('searches and sorts addresses by their text, and never locations', function () {
    Shop::create(['name' => 'B', 'address' => 'Zeytun 4', 'dock' => '{"lat":1,"lng":2}']);
    Shop::create(['name' => 'A', 'address' => 'Arabkir 2', 'dock' => '{"lat":1,"lng":2}']);

    getJson(route('admin.api.records.index', ['shops', 'search' => 'Arab']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.fields.address.address', 'Arabkir 2');

    getJson(route('admin.api.records.index', ['shops', 'sort' => 'address', 'direction' => 'asc']))
        ->assertJsonPath('data.0.fields.address.address', 'Arabkir 2');

    expect(Location::make('Pin')->longitude('lng')->sortable()->searchable())
        ->isSortable()->toBeFalse()
        ->isSearchable()->toBeFalse();
});

it('sends the map, search and parts settings without the server key', function () {
    config(['admin.maps.providers.google.key' => 'server-secret', 'admin.maps.providers.google.browser_key' => 'browser-key']);

    $response = getJson(route('admin.api.resources.show', 'shops'))->assertOk();
    $fields = collect($response->json('data.fields'))->keyBy('attribute');

    expect($fields['address']['meta'])->toMatchArray([
        'autocomplete' => true,
        'as_you_type' => true,
        'coordinates' => true,
        'parts' => ['city', 'postcode', 'country_code'],
        'countries' => ['am', 'ge'],
        'map' => [
            'driver' => 'leaflet',
            'tiles' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => config('admin.maps.providers.osm.attribution'),
            'max_zoom' => 19,
        ],
        'center' => [20.0, 0.0],
        'zoom' => 2,
    ])
        ->and($fields['billing_address']['meta'])->toMatchArray(['autocomplete' => false, 'as_you_type' => false, 'coordinates' => false, 'parts' => []])
        ->and($fields['depot']['meta'])->toMatchArray(['search' => false, 'center' => [40.18, 44.51], 'zoom' => 12])
        ->and($fields['dock']['meta']['map'])->toBe(['driver' => 'google', 'key' => 'browser-key']);

    expect($response->getContent())->not->toContain('server-secret');
});

it('offers no suggestions as you type with nominatim', function () {
    config(['admin.maps.providers.osm.geocoder' => 'nominatim']);

    expect(shopField('address')->meta()['as_you_type'])->toBeFalse()
        ->and(shopField('pin_lat')->meta())->toMatchArray(['search' => true, 'as_you_type' => false]);
});

it('refuses unknown providers, parts, countries, zooms and points', function (Closure $make, string $exception) {
    expect($make)->toThrow($exception);
})->with([
    'an unknown provider' => [fn () => Address::make('Address')->provider('nope')->meta(), InvalidArgumentException::class],
    'a provider with no geocoder' => [function () {
        config(['admin.maps.providers.osm.geocoder' => Text::class]);
        Location::make('Pin')->json()->search()->meta();
    }, InvalidArgumentException::class],
    'an unknown part' => [fn () => Address::make('Address')->parts(['street_name' => 'street']), InvalidArgumentException::class],
    'a three-letter country' => [fn () => Address::make('Address')->countries(['arm']), InvalidArgumentException::class],
    'zoom 0' => [fn () => Location::make('Pin')->zoom(0), InvalidArgumentException::class],
    'a centre off the globe' => [fn () => Location::make('Pin')->center(95, 0), InvalidArgumentException::class],
    'coordinates in the address column' => [fn () => Address::make('Address')->coordinates('address', 'lng'), InvalidArgumentException::class],
    'a longitude in the latitude column' => [fn () => Location::make('Pin', 'lat')->longitude('lat'), InvalidArgumentException::class],
]);

it('needs the longitude column or json() for a location, and distinct columns for an address', function () {
    $resource = new ShopResource;

    expect(fn () => Location::make('Pin')->forResource($resource))->toThrow(LogicException::class, 'longitude()')
        ->and(fn () => Address::make('Address')->coordinates('lat', 'lng')->parts(['city' => 'lat'])->forResource($resource))->toThrow(LogicException::class)
        ->and(Location::make('Pin', 'lat')->longitude('lng')->writtenAttributes())->toBe(['lat', 'lng'])
        ->and(Address::make('Address')->coordinates('spot')->parts(['city' => 'town'])->writtenAttributes())->toBe(['address', 'spot', 'town']);
});

it('cannot be translatable, repeated or edited inline', function (Closure $make) {
    expect(fn () => $make()->translatable())->toThrow(LogicException::class)
        ->and(fn () => Repeater::make('Stops')->fields([$make()]))->toThrow(LogicException::class)
        ->and(fn () => $make()->inlineEditable())->toThrow(LogicException::class);
})->with([
    'address' => [fn () => Address::make('Address')],
    'location' => [fn () => Location::make('Pin')->json()],
]);
