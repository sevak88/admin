<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Shop;
use WebtopUs\Admin\Tests\Fixtures\ShopPolicy;
use WebtopUs\Admin\Tests\Fixtures\ShopResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Shop::class, OpenPolicy::class);
    Admin::resources([ShopResource::class]);
    actingAs(User::named('editor'), 'admin');
    Http::preventStrayRequests();
});

/**
 * @param  array<string, string>  $query
 */
function placesUrl(string $attribute, array $query = []): string
{
    return route('admin.api.fields.places', ['shops', $attribute, ...$query]);
}

/**
 * A Photon feature, as its /api answers.
 *
 * @param  array<string, string>  $properties
 * @return array<string, mixed>
 */
function photonFeature(float $lat, float $lng, array $properties): array
{
    return ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]], 'properties' => $properties];
}

it('suggests places from Photon with only the parts the field declares', function () {
    Http::fake(['photon.komoot.io/api*' => Http::response(['features' => [
        photonFeature(40.1811, 44.5136, ['osm_type' => 'N', 'osm_id' => '17', 'name' => 'Cafe Central', 'street' => 'Abovyan Street', 'housenumber' => '1', 'postcode' => '0001', 'city' => 'Yerevan', 'country' => 'Armenia', 'countrycode' => 'AM']),
        photonFeature(41.7151, 44.8271, ['osm_type' => 'W', 'osm_id' => '9', 'street' => 'Rustaveli Avenue', 'housenumber' => '5', 'city' => 'Tbilisi', 'country' => 'Georgia', 'countrycode' => 'GE']),
        photonFeature(48.8566, 2.3522, ['osm_type' => 'R', 'osm_id' => '7', 'name' => 'Paris', 'type' => 'city', 'country' => 'France', 'countrycode' => 'FR']),
    ]])]);

    getJson(placesUrl('address', ['q' => '  Abovyan  ']))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => 'N17',
            'label' => 'Cafe Central, Abovyan Street 1, 0001 Yerevan, Armenia',
            'lat' => 40.1811,
            'lng' => 44.5136,
            'parts' => ['city' => 'Yerevan', 'postcode' => '0001', 'country_code' => 'AM'],
        ])
        ->assertJsonPath('data.1.label', 'Rustaveli Avenue 5, Tbilisi, Georgia');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://photon.komoot.io/api?')
        && $request['q'] === 'Abovyan'
        && (int) $request['limit'] === 20
        && $request['lang'] === 'en'
        && str_starts_with($request->header('User-Agent')[0], 'webtop-us/admin'));
});

it('caches Photon answers, and never failures', function () {
    Http::fakeSequence('photon.komoot.io/*')
        ->push('', 503)
        ->push(['features' => [photonFeature(1, 2, ['name' => 'Spot', 'countrycode' => 'AM'])]]);

    getJson(placesUrl('address', ['q' => 'Spot']))->assertStatus(502);
    getJson(placesUrl('address', ['q' => 'Spot']))->assertOk()->assertJsonCount(1, 'data');
    getJson(placesUrl('address', ['q' => 'Spot']))->assertOk()->assertJsonCount(1, 'data');

    Http::assertSentCount(2);
});

it('writes the house number first where the country does', function () {
    Http::fake(['photon.komoot.io/*' => Http::response(['features' => [
        photonFeature(40.7, -74, ['street' => 'Broadway', 'housenumber' => '350', 'city' => 'New York', 'postcode' => '10013', 'state' => 'New York', 'country' => 'United States', 'countrycode' => 'US']),
    ]])]);

    getJson(placesUrl('pin_lat', ['q' => 'Broadway']))
        ->assertOk()
        ->assertJsonPath('data.0.label', '350 Broadway, 10013 New York, United States')
        ->assertJsonPath('data.0.parts', []);
});

it('searches Nominatim with its country and language filters', function () {
    config(['admin.maps.providers.osm.geocoder' => 'nominatim', 'admin.maps.providers.osm.url' => 'https://geo.example.test/']);
    app()->setLocale('de');

    Http::fake(['geo.example.test/search*' => Http::response([[
        'place_id' => 5, 'osm_type' => 'way', 'osm_id' => 99, 'lat' => '40.18', 'lon' => '44.51', 'display_name' => 'Abovyan, Jerewan, Armenien',
        'address' => ['road' => 'Abovyan', 'town' => 'Jerewan', 'postcode' => '0001', 'country' => 'Armenien', 'country_code' => 'am'],
    ]])]);

    getJson(placesUrl('address', ['q' => 'Abovyan']))
        ->assertOk()
        ->assertJsonPath('data.0', [
            'id' => 'way:99',
            'label' => 'Abovyan, Jerewan, Armenien',
            'lat' => 40.18,
            'lng' => 44.51,
            'parts' => ['city' => 'Jerewan', 'postcode' => '0001', 'country_code' => 'AM'],
        ]);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://geo.example.test/search?')
        && $request['countrycodes'] === 'am,ge'
        && $request['accept-language'] === 'de'
        && $request['format'] === 'jsonv2');
});

it('autocompletes with Google, then finds the chosen place in the same session', function () {
    config(['admin.maps.provider' => 'google', 'admin.maps.providers.google.key' => 'server-key']);

    Http::fake([
        'places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [
            ['placePrediction' => ['placeId' => 'ChIJ-abc_1', 'text' => ['text' => 'Abovyan Street 1, Yerevan, Armenia']]],
            ['queryPrediction' => ['text' => ['text' => 'abovyan cafes']]],
        ]]),
        'places.googleapis.com/v1/places/ChIJ-abc_1*' => Http::response([
            'id' => 'ChIJ-abc_1',
            'formattedAddress' => 'Abovyan St 1, Yerevan 0001, Armenia',
            'location' => ['latitude' => 40.1811, 'longitude' => 44.5136],
            'addressComponents' => [
                ['longText' => '1', 'shortText' => '1', 'types' => ['street_number']],
                ['longText' => 'Abovyan Street', 'shortText' => 'Abovyan St', 'types' => ['route']],
                ['longText' => 'Yerevan', 'shortText' => 'Yerevan', 'types' => ['locality', 'political']],
                ['longText' => '0001', 'shortText' => '0001', 'types' => ['postal_code']],
                ['longText' => 'Armenia', 'shortText' => 'AM', 'types' => ['country', 'political']],
            ],
        ]),
    ]);

    getJson(placesUrl('address', ['q' => 'Abovyan', 'session' => 'a1b2-c3']))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => 'ChIJ-abc_1', 'label' => 'Abovyan Street 1, Yerevan, Armenia', 'lat' => null, 'lng' => null,
            'parts' => ['city' => null, 'postcode' => null, 'country_code' => null],
        ]]]);

    getJson(route('admin.api.fields.places.find', ['shops', 'address', 'id' => 'ChIJ-abc_1', 'session' => 'a1b2-c3']))
        ->assertOk()
        ->assertJsonPath('data', [
            'id' => 'ChIJ-abc_1',
            'label' => 'Abovyan St 1, Yerevan 0001, Armenia',
            'lat' => 40.1811,
            'lng' => 44.5136,
            'parts' => ['city' => 'Yerevan', 'postcode' => '0001', 'country_code' => 'AM'],
        ]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://places.googleapis.com/v1/places:autocomplete'
        && $request->header('X-Goog-Api-Key') === ['server-key']
        && $request['input'] === 'Abovyan'
        && $request['includedRegionCodes'] === ['am', 'ge']
        && $request['sessionToken'] === 'a1b2-c3');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://places.googleapis.com/v1/places/ChIJ-abc_1?')
        && $request->header('X-Goog-FieldMask') === ['id,formattedAddress,location,addressComponents']
        && $request['sessionToken'] === 'a1b2-c3');
});

it('answers 404 for a place Google does not know, and 502 without logging the key when Google refuses', function () {
    config(['admin.maps.provider' => 'google', 'admin.maps.providers.google.key' => 'server-key']);
    Log::spy();

    Http::fake([
        'places.googleapis.com/v1/places/unknown*' => Http::response(['error' => ['message' => 'Not found']], 404),
        'places.googleapis.com/v1/places:autocomplete' => Http::response(['error' => ['message' => 'API key not valid.']], 400),
    ]);

    getJson(route('admin.api.fields.places.find', ['shops', 'address', 'id' => 'unknown']))->assertNotFound();

    getJson(placesUrl('address', ['q' => 'Abovyan']))
        ->assertStatus(502)
        ->assertExactJson(['message' => 'The place search is not answering. Try again in a moment.']);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['error'] === 'Google Places answered 400: API key not valid.'
        && ! str_contains(json_encode($context), 'server-key'));
});

it('asks nothing of Google without a key', function () {
    config(['admin.maps.provider' => 'google', 'admin.maps.providers.google.key' => null]);
    Http::fake();

    getJson(placesUrl('address', ['q' => 'Abovyan']))->assertStatus(502);

    Http::assertNothingSent();
});

it('answers 502 when the geocoder cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('Timed out'));

    getJson(placesUrl('address', ['q' => 'Abovyan']))->assertStatus(502);
});

it('answers only for fields that search places', function (string $attribute) {
    Http::fake();

    getJson(placesUrl($attribute, ['q' => 'Abovyan']))->assertNotFound();

    Http::assertNothingSent();
})->with(['an address without autocomplete' => 'billing_address', 'a location without search' => 'depot', 'a text field' => 'name', 'an unknown field' => 'nope']);

it('checks the form ability before asking the provider', function () {
    Http::fake();
    Gate::policy(Shop::class, ShopPolicy::class);

    actingAs(User::named('viewer'), 'admin');
    getJson(placesUrl('address', ['q' => 'Abovyan']))->assertForbidden();

    $shop = Shop::create(['name' => 'Cafe', 'dock' => '{"lat":1,"lng":2}']);
    getJson(placesUrl('address', ['q' => 'Abovyan', 'record' => (string) $shop->getKey()]))->assertForbidden();

    auth('admin')->logout();
    getJson(placesUrl('address', ['q' => 'Abovyan']))->assertUnauthorized();

    Http::assertNothingSent();
});

it('validates the text, the session and the ID', function (array $query, string $error) {
    Http::fake();

    getJson(placesUrl('address', $query))->assertUnprocessable()->assertJsonValidationErrors($error);
})->with([
    'no text' => [[], 'q'],
    'one letter' => [['q' => 'a'], 'q'],
    'a session with spaces' => [['q' => 'Abovyan', 'session' => 'a b'], 'session'],
]);
