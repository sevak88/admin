<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Price;
use WebtopUs\Admin\Fields\Time;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Service;
use WebtopUs\Admin\Tests\Fixtures\ServiceResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Service::class, OpenPolicy::class);
    Admin::resources([ServiceResource::class]);
    actingAs(User::named('editor'), 'admin');
});

it('stores a price as a decimal, and a minor-unit price as integer cents', function (mixed $price, mixed $fee, string $storedPrice, int $storedFee) {
    $response = postJson(route('admin.api.records.store', 'services'), ['name' => 'Repair', 'price' => $price, 'fee' => $fee])
        ->assertCreated()
        ->assertJsonPath('data.fields.price', $storedPrice);

    $row = DB::table('services')->find($response->json('data.id'));

    // SQLite gives decimal columns numeric affinity, so the stored text is read back as a number.
    expect((float) $row->price)->toBe((float) $storedPrice)
        ->and((int) $row->fee)->toBe($storedFee);
})->with([
    'strings' => ['1299.5', '12.05', '1299.50', 1205],
    'numbers' => [1299.5, 12, '1299.50', 1200],
    'whole and cents' => ['0', '0.07', '0.00', 7],
]);

it('sends prices as decimal strings with fixed places', function () {
    $service = Service::query()->create(['name' => 'Repair', 'price' => 5, 'fee' => 1999]);

    getJson(route('admin.api.records.show', ['services', $service]))
        ->assertJsonPath('data.fields.price', '5.00')
        ->assertJsonPath('data.fields.fee', '19.99');
});

it('returns null for an empty price', function () {
    $service = Service::query()->create(['name' => 'Repair']);

    getJson(route('admin.api.records.show', ['services', $service]))
        ->assertJsonPath('data.fields.price', null)
        ->assertJsonPath('data.fields.fee', null);
});

it('refuses prices that are not numbers, have too many decimals or break the limits', function (mixed $price) {
    postJson(route('admin.api.records.store', 'services'), ['name' => 'Repair', 'price' => $price])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('price');
})->with(['text' => 'ten', 'three decimals' => '1.005', 'below min' => '-1', 'above max' => '100000.01']);

it('asks for a whole number when a price has no decimal places', function () {
    $rules = Price::make('Ticket Price')->currency('JPY')->decimals(0)->validationRules(FieldContext::Create);

    expect(Validator::make(['ticket_price' => '1500'], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['ticket_price' => '1500.5'], $rules)->errors()->first('ticket_price'))->toBe('The ticket price field must be an integer.');
});

it('describes the currency and decimals to the frontend', function () {
    expect(Price::make('Fee')->currency('usd')->decimals(0)->meta())->toBe([
        'currency' => 'USD',
        'decimals' => 0,
        'min' => null,
        'max' => null,
    ]);
});

it('refuses a currency that is not a three-letter code and decimals outside 0 to 4', function (Closure $configure) {
    $configure(Price::make('Price'));
})->with([
    'currency' => [fn (Price $price) => $price->currency('euro')],
    'decimals' => [fn (Price $price) => $price->decimals(5)],
])->throws(InvalidArgumentException::class);

it('stores times with seconds and sends them as the input expects', function () {
    $response = postJson(route('admin.api.records.store', 'services'), ['name' => 'Repair', 'opens_at' => '09:15', 'closes_at' => '17:30:45'])
        ->assertCreated()
        ->assertJsonPath('data.fields.opens_at', '09:15')
        ->assertJsonPath('data.fields.closes_at', '17:30:45');

    $row = DB::table('services')->find($response->json('data.id'));

    expect($row->opens_at)->toBe('09:15:00')
        ->and($row->closes_at)->toBe('17:30:45');
});

it('refuses times in the wrong format, off the minute step or outside the limits', function (string $attribute, string $time) {
    postJson(route('admin.api.records.store', 'services'), ['name' => 'Repair', $attribute => $time])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($attribute);
})->with([
    'not a time' => ['opens_at', 'noon'],
    'seconds when not allowed' => ['opens_at', '09:15:00'],
    'missing seconds' => ['closes_at', '17:30'],
    'off the step' => ['opens_at', '09:10'],
    'before min' => ['opens_at', '05:45'],
    'after max' => ['opens_at', '12:15'],
    'impossible hour' => ['opens_at', '24:00'],
]);

it('explains a time off the minute step', function () {
    $response = postJson(route('admin.api.records.store', 'services'), ['name' => 'Repair', 'opens_at' => '09:10'])->assertUnprocessable();

    expect($response->json('errors.opens_at.0'))->toBe('The Opens At field must be a multiple of 15 minutes.');
});

it('describes the time limits to the frontend', function () {
    expect(Time::make('Opens At')->minuteStep(15)->min('06:00')->max('12:00')->meta())
        ->toBe(['with_seconds' => false, 'minute_step' => 15, 'min' => '06:00', 'max' => '12:00']);
});

it('refuses minute steps that do not divide an hour and limits that are not times', function (Closure $configure) {
    $configure(Time::make('Opens At'));
})->with([
    'step' => [fn (Time $time) => $time->minuteStep(7)],
    'min' => [fn (Time $time) => $time->min('9am')],
    'max' => [fn (Time $time) => $time->max('25:00')],
])->throws(InvalidArgumentException::class);

it('sorts by price and time', function () {
    Service::query()->create(['name' => 'B', 'price' => '20.00', 'opens_at' => '06:00:00']);
    Service::query()->create(['name' => 'A', 'price' => '3.00', 'opens_at' => '11:00:00']);

    expect(getJson(route('admin.api.records.index', ['services', 'sort' => 'price']))->json('data.*.title'))->toBe(['A', 'B'])
        ->and(getJson(route('admin.api.records.index', ['services', 'sort' => 'opens_at']))->json('data.*.title'))->toBe(['B', 'A']);
});
