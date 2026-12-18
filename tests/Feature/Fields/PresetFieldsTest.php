<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Country;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Locale;
use WebtopUs\Admin\Fields\Month;
use WebtopUs\Admin\Fields\PresetSelect;
use WebtopUs\Admin\Fields\Rating;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Slider;
use WebtopUs\Admin\Fields\Timezone;
use WebtopUs\Admin\Fields\Year;
use WebtopUs\Admin\Filters\SelectFilter;
use WebtopUs\Admin\Support\Countries;
use WebtopUs\Admin\Support\Languages;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Tests\Fixtures\Venue;
use WebtopUs\Admin\Tests\Fixtures\VenueResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Venue::class, OpenPolicy::class);
    Admin::resources([VenueResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function storeVenue(array $attributes): TestResponse
{
    return postJson(route('admin.api.records.store', 'venues'), ['name' => 'Hall', ...$attributes]);
}

/**
 * @return list<int|string>
 */
function optionValues(PresetSelect $field): array
{
    return array_column($field->meta()['options'], 'value');
}

it('saves and returns every preset field', function () {
    $values = [
        'country' => 'AM', 'markets' => ['DE', 'AM'], 'timezone' => 'Asia/Yerevan', 'language' => 'pt_BR',
        'opened' => 1999, 'rating' => 6, 'volume' => 10.5, 'season' => '2026-11', 'billed_from' => '2026-12',
    ];

    $response = storeVenue($values)->assertCreated();

    expect(collect($response->json('data.fields'))->only(array_keys($values))->all())->toEqual($values);

    $row = DB::table('venues')->sole();

    expect($row->season)->toBe('2026-11')
        ->and($row->billed_from)->toStartWith('2026-12-01')
        ->and(json_decode($row->markets, true))->toBe(['DE', 'AM']);
});

it('refuses values outside each field\'s list, range or format', function (string $attribute, mixed $value, ?string $errorKey = null) {
    storeVenue([$attribute => $value])->assertUnprocessable()->assertJsonValidationErrors($errorKey ?? $attribute);
})->with([
    'unknown country' => ['country', 'XX'],
    'lowercase country' => ['country', 'am'],
    'excluded country' => ['country', 'AQ'],
    'country not in only()' => ['markets', ['AM', 'FR'], 'markets.1'],
    'unknown timezone' => ['timezone', 'Asia/Nowhere'],
    'unknown language' => ['language', 'xx'],
    'year before' => ['opened', 1989],
    'year after' => ['opened', 2031],
    'year text' => ['opened', 'soon'],
    'no stars' => ['rating', 0],
    'too many stars' => ['rating', 7],
    'half stars' => ['rating', 2.5],
    'slider below' => ['volume', -1],
    'slider above' => ['volume', 11.5],
    'slider text' => ['volume', 'loud'],
    'month 13' => ['season', '2026-13'],
    'month with a day' => ['season', '2026-11-01'],
    'month before' => ['season', '2020-02'],
    'month after' => ['season', '2030-11'],
    'year of three digits' => ['billed_from', '0999-01'],
    'month as a list' => ['season', ['2026-11']],
]);

it('leaves every preset field optional', function () {
    storeVenue(['country' => null, 'timezone' => null, 'language' => null, 'opened' => null, 'rating' => null, 'volume' => null, 'season' => null, 'billed_from' => null])
        ->assertCreated();
});

it('lists every ISO country and language once, named and sorted', function () {
    expect(Countries::NAMES)->toHaveCount(249)
        ->and(Languages::NAMES)->toHaveCount(183)
        ->and(Country::all())->toHaveCount(249)
        ->and(Country::all()['AM'])->toBe('Armenia')
        ->and(Locale::all()['hy'])->toBe('Armenian')
        ->and(array_key_first(Country::all()))->toBe('AF')
        ->and(Timezone::all()['America/New_York'])->toBe('America/New York')
        ->and(array_filter(Country::all(), fn (string $name): bool => strlen($name) < 3))->toBe([])
        ->and(array_filter(Locale::all(), fn (string $name): bool => strlen($name) < 3))->toBe([]);
});

it('names countries and languages in the admin\'s language, sorted for it', function () {
    app()->setLocale('de');

    expect(Country::all()['AM'])->toBe('Armenien')
        ->and(Locale::all()['hy'])->toBe('Armenisch')
        ->and(array_search('EG', array_keys(Country::all()), true))->toBeLessThan(5);

    app()->setLocale('fr');

    expect(Locale::all()['hy'])->toBe('Arménien');
})->skip(! extension_loaded('intl'), 'Needs the intl extension.');

it('names countries in English for a language intl does not know', function () {
    app()->setLocale('zz');

    expect(Country::all()['AM'])->toBe('Armenia');
});

it('narrows, orders and adds options', function () {
    expect(array_slice(optionValues(Country::make('Country')->except(['AQ'])->first(['GE', 'AM', 'ZZ'])), 0, 3))->toBe(['GE', 'AM', 'AF'])
        ->and(optionValues(Country::make('Country')->except(['AQ'])))->toHaveCount(248)->not->toContain('AQ')
        ->and(optionValues(Country::make('Country')->only(['GE', 'AM'])))->toBe(['AM', 'GE'])
        ->and(optionValues(Country::make('Country')->add(['XK' => 'Kosovo'])))->toContain('XK')->toHaveCount(250)
        ->and(Country::make('Country')->only(['AM'])->add(['AM' => 'Hayastan'])->meta()['options'][0]['label'])->toBe('Hayastan');
});

it('lists years newest first, around the current year unless set', function () {
    expect(optionValues(Year::make('Year')->min(2024)->max(2026)))->toBe([2026, 2025, 2024])
        ->and(optionValues(Year::make('Year')))->toHaveCount(111)
        ->and(optionValues(Year::make('Year')->max(1800))[0])->toBe(1800)
        ->and(optionValues(Year::make('Year')->min(3000)))->toBe([3000]);
});

it('adds current offsets to timezones', function () {
    $options = collect(Timezone::make('Timezone')->withOffsets()->only(['Asia/Yerevan', 'UTC'])->meta()['options']);

    expect($options->pluck('label')->all())->toBe(['Asia/Yerevan (UTC+04:00)', 'UTC (UTC+00:00)']);
});

it('keeps a stored value that is no longer offered, and names it', function () {
    $venue = Venue::query()->create(['name' => 'Base', 'country' => 'AQ', 'timezone' => 'Asia/Calcutta', 'markets' => ['FR'], 'opened' => 1950]);

    getJson(route('admin.api.records.edit', ['venues', $venue]))
        ->assertJsonPath('data.labels.country.AQ', 'Antarctica')
        ->assertJsonPath('data.labels.markets.FR', 'France')
        ->assertJsonMissingPath('data.labels.timezone');

    putJson(route('admin.api.records.update', ['venues', $venue]), ['name' => 'Base 2', 'country' => 'AQ', 'timezone' => 'Asia/Calcutta', 'markets' => ['FR', 'AM'], 'opened' => 1950])->assertOk();
    putJson(route('admin.api.records.update', ['venues', $venue]), ['name' => 'Base 2', 'country' => 'XX'])->assertUnprocessable();

    storeVenue(['country' => 'AQ'])->assertUnprocessable();
});

it('accepts only what it offers when the field depends on others', function () {
    $venue = Venue::query()->create(['name' => 'Base', 'country' => 'AQ']);
    $field = Country::make('Country')->dependsOn('name', fn (Country $country) => $country->only(['AM']));

    $field->applyDependencies(['name' => 'Base']);

    expect(validator(['country' => 'AQ'], $field->validationRules(FieldContext::Update, $venue))->fails())->toBeTrue()
        ->and(validator(['country' => 'AM'], $field->validationRules(FieldContext::Update, $venue))->fails())->toBeFalse();
});

it('exports names, even of values no longer offered, and numbers as numbers', function () {
    $venue = new Venue(['country' => 'AQ', 'markets' => ['AM', 'FR'], 'opened' => '1999', 'rating' => '4', 'volume' => '7.5', 'season' => '2026-11']);

    expect(Country::make('Country')->except(['AQ'])->exportValue($venue))->toBe('Antarctica')
        ->and(Country::make('Markets')->multiple()->only(['AM'])->exportValue($venue))->toBe('Armenia, France')
        ->and(Year::make('Opened')->exportValue($venue))->toBe(1999)
        ->and(Rating::make('Rating')->exportValue($venue))->toBe(4)
        ->and(Slider::make('Volume')->exportValue($venue))->toBe(7.5)
        ->and(Month::make('Season')->exportValue($venue))->toBe('2026-11')
        ->and(Year::make('Opened')->exportValue(new Venue))->toBeNull();
});

it('reads a month from text, a date and a cast date, and nothing else', function (mixed $stored, ?string $expected) {
    expect(Month::make('Season')->resolve(new Venue(['season' => $stored])))->toBe($expected);
})->with([
    'month' => ['2026-11', '2026-11'],
    'date' => ['2026-11-05', '2026-11'],
    'object' => [new DateTimeImmutable('2026-11-05'), '2026-11'],
    'text' => ['soon', null],
    'null' => [null, null],
]);

it('reuses the select component, and sends limits to the others', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'venues'))->json('data.fields'))->keyBy('attribute');

    expect($fields->only(['country', 'markets', 'timezone', 'language', 'opened'])->pluck('component')->unique()->values()->all())->toBe(['select'])
        ->and($fields['rating']['meta'])->toBe(['max' => 6])
        ->and($fields['volume']['meta'])->toBe(['min' => 0, 'max' => 11, 'step' => 0.5, 'suffix' => ' dB'])
        ->and($fields['season']['meta'])->toBe(['min' => '2020-03', 'max' => '2030-10']);
});

it('offers its list to a filter', function () {
    expect(SelectFilter::make('Country')->options(fn (): array => Country::all())->valueLabel('AM'))->toBe('Armenia');
});

it('refuses options of the host and limits that cannot be met', function (Closure $configure) {
    $configure();
})->with([
    'options' => [fn () => Country::make('Country')->options(['AM' => 'Armenia'])],
    'enum' => [fn () => Country::make('Country')->enum(ProductStatus::class)],
    'one star' => [fn () => Rating::make('Rating')->max(1)],
    'eleven stars' => [fn () => Rating::make('Rating')->max(11)],
    'slider range' => [fn () => Slider::make('Volume')->min(10)->max(10)->meta()],
    'slider step' => [fn () => Slider::make('Volume')->step(0)->meta()],
    'month limit' => [fn () => Month::make('Season')->min('2026-13')],
    'year range' => [fn () => Year::make('Year')->min(2030)->max(2020)->meta()],
    'translatable' => [fn (): Field => Slider::make('Volume')->translatable()],
])->throws(LogicException::class);

it('works inside a repeater', function () {
    $repeater = Repeater::make('Markets')->fields([Country::make('Country'), Rating::make('Rating'), Month::make('Season'), Year::make('Opened'), Slider::make('Volume')]);
    $item = ['country' => 'AM', 'rating' => 4, 'season' => '2026-11', 'opened' => 2020, 'volume' => 7];
    $venue = new Venue(['name' => 'Hall']);

    $repeater->fill($venue, [$item]);

    expect($repeater->resolve($venue))->toBe([$item])
        ->and(validator(['markets' => [$item]], $repeater->validationRules(FieldContext::Update, $venue))->fails())->toBeFalse();
});

it('leaves a plain select strict about its options', function () {
    $venue = Venue::query()->create(['name' => 'Base', 'country' => 'AQ']);

    expect(validator(['country' => 'AQ'], Select::make('Country')->options(['AM' => 'Armenia'])->validationRules(FieldContext::Update, $venue))->fails())->toBeTrue();
});

it('can be edited inline', function (Field $field) {
    expect($field->inlineEditable()->isInlineEditable())->toBeTrue();
})->with([
    'country' => [fn () => Country::make('Country')], 'rating' => [fn () => Rating::make('Rating')], 'slider' => [fn () => Slider::make('Volume')],
    'month' => [fn () => Month::make('Season')], 'year' => [fn () => Year::make('Opened')],
]);
