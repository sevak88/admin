<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Condition;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\DateRange;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\Campaign;
use WebtopUs\Admin\Tests\Fixtures\CampaignResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Campaign::class, OpenPolicy::class);
    Admin::resources([CampaignResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function storeRange(array $attributes): TestResponse
{
    return postJson(route('admin.api.records.store', 'campaigns'), ['name' => 'Spring', ...$attributes]);
}

function campaignWithFields(array $fields): Resource
{
    return new class($fields) extends Resource
    {
        /**
         * @param  array<int, mixed>  $items
         */
        public function __construct(private array $items = []) {}

        public static function model(): string
        {
            return Campaign::class;
        }

        public function fields(): array
        {
            return $this->items;
        }
    };
}

it('writes both columns and reads them as one value', function () {
    storeRange([
        'starts_on' => ['start' => '2026-03-01', 'end' => '2026-03-31'],
        'opens_at' => ['start' => '2026-03-01T09:30', 'end' => '2026-03-01T18:00'],
        'valid_from' => ['start' => '2026-05-01', 'end' => null],
    ])->assertCreated()
        ->assertJsonPath('data.fields.starts_on', ['start' => '2026-03-01', 'end' => '2026-03-31'])
        ->assertJsonPath('data.fields.opens_at', ['start' => '2026-03-01T09:30', 'end' => '2026-03-01T18:00'])
        ->assertJsonPath('data.fields.valid_from', ['start' => '2026-05-01', 'end' => null]);

    expect(DB::table('campaigns')->sole())
        ->starts_on->toStartWith('2026-03-01')->ends_on->toStartWith('2026-03-31')
        ->opens_at->toBe('2026-03-01 09:30:00')->closes_at->toBe('2026-03-01 18:00:00')
        ->valid_from->toBe('2026-05-01')->valid_to->toBeNull();
});

it('is empty when both columns are, and clears both', function (mixed $empty) {
    $campaign = Campaign::query()->create(['name' => 'Spring', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);

    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Spring', 'starts_on' => $empty])->assertOk()->assertJsonPath('data.fields.starts_on', null);

    expect(DB::table('campaigns')->sole())->starts_on->toBeNull()->ends_on->toBeNull();
})->with(['null' => [null], 'empty parts' => [['start' => null, 'end' => null]]]);

it('leaves both columns alone when it is not sent', function () {
    $campaign = Campaign::query()->create(['name' => 'Spring', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);

    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Summer'])->assertOk()->assertJsonPath('data.fields.starts_on.end', '2026-03-31');
});

it('takes one day as a range', function () {
    storeRange(['starts_on' => ['start' => '2026-03-01', 'end' => '2026-03-01']])->assertCreated();
});

it('refuses ranges that are backwards, half chosen, outside the limits or malformed', function (string $attribute, mixed $value, string $errorKey) {
    storeRange([$attribute => $value])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'backwards' => ['starts_on', ['start' => '2026-03-02', 'end' => '2026-03-01'], 'starts_on.end'],
    'no end' => ['starts_on', ['start' => '2026-03-02', 'end' => null], 'starts_on.end'],
    'no start' => ['starts_on', ['start' => null, 'end' => '2026-03-02'], 'starts_on.start'],
    'end without start when open' => ['valid_from', ['start' => null, 'end' => '2026-03-02'], 'valid_from.start'],
    'before min' => ['starts_on', ['start' => '2025-12-31', 'end' => '2026-01-02'], 'starts_on.start'],
    'after max' => ['starts_on', ['start' => '2026-12-30', 'end' => '2027-01-01'], 'starts_on.end'],
    'not a date' => ['starts_on', ['start' => 'soon', 'end' => '2026-03-02'], 'starts_on.start'],
    'impossible date' => ['starts_on', ['start' => '2026-02-30', 'end' => '2026-03-02'], 'starts_on.start'],
    'time where days are asked' => ['starts_on', ['start' => '2026-03-01T10:00', 'end' => '2026-03-02'], 'starts_on.start'],
    'backwards times' => ['opens_at', ['start' => '2026-03-01T10:00', 'end' => '2026-03-01T09:00'], 'opens_at.end'],
    'text' => ['starts_on', '2026-03-01', 'starts_on'],
    'extra part' => ['starts_on', ['start' => '2026-03-01', 'end' => '2026-03-02', 'ends_on' => 'x'], 'starts_on'],
    'nested start' => ['starts_on', ['start' => ['x'], 'end' => '2026-03-02'], 'starts_on.start'],
    'nested end' => ['starts_on', ['start' => '2026-03-02', 'end' => ['x']], 'starts_on.end'],
    'numbers' => ['starts_on', ['start' => 20260301, 'end' => 20260302], 'starts_on.start'],
]);

it('accepts the whole last day allowed, with times too', function () {
    $field = DateRange::make('Doors', 'opens_at')->endsAt('closes_at')->withTime()->max('2026-12-31');
    $passes = fn (string $end): bool => validator(['opens_at' => ['start' => '2026-12-31T08:00', 'end' => $end]], $field->validationRules(FieldContext::Create))->passes();

    expect($passes('2026-12-31T23:59'))->toBeTrue()->and($passes('2027-01-01T00:00'))->toBeFalse();
});

it('needs both dates when required, or only the first when open-ended', function () {
    $fails = fn (DateRange $field, mixed $value): array => array_keys(validator(['a' => $value], $field->endsAt('b')->rules(['required'])->validationRules(FieldContext::Create))->errors()->toArray());

    expect($fails(DateRange::make('Range', 'a'), null))->toContain('a')
        ->and($fails(DateRange::make('Range', 'a'), ['start' => null, 'end' => null]))->toBe(['a.start', 'a.end'])
        ->and($fails(DateRange::make('Range', 'a')->openEnded(), ['start' => null, 'end' => null]))->toBe(['a.start'])
        ->and($fails(DateRange::make('Range', 'a')->openEnded(), ['start' => '2026-01-01', 'end' => null]))->toBe([]);
});

it('names errors after the field and the end', function () {
    expect(storeRange(['starts_on' => ['start' => '2026-03-02', 'end' => '2026-03-01']])->json('errors')['starts_on.end'][0])
        ->toBe('The Season end field must be a date after or equal to Season start.');
});

it('sorts by the first date', function () {
    Campaign::query()->create(['name' => 'Late', 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-02']);
    Campaign::query()->create(['name' => 'Early', 'starts_on' => '2026-03-01', 'ends_on' => '2026-11-01']);

    expect(getJson(route('admin.api.records.index', ['campaigns', 'sort' => 'starts_on', 'direction' => 'asc']))->json('data.*.title'))->toBe(['Early', 'Late']);
});

it('records one change for both columns in the audit log', function () {
    $campaign = Campaign::query()->create(['name' => 'Spring', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);

    putJson(route('admin.api.records.update', ['campaigns', $campaign]), ['name' => 'Spring', 'starts_on' => ['start' => '2026-03-01', 'end' => '2026-04-01']])->assertOk();

    expect(AdminAuditLog::query()->sole()->changes)->toHaveKeys(['starts_on'])
        ->and(AdminAuditLog::query()->sole()->changes['starts_on']['new'])->toBe(['start' => '2026-03-01', 'end' => '2026-04-01']);
});

it('exports both dates in one cell', function () {
    $campaign = new Campaign(['starts_on' => '2026-03-01', 'ends_on' => '2026-03-31', 'opens_at' => '2026-03-01 09:30:00', 'valid_from' => '2026-05-01']);

    expect(DateRange::make('Season', 'starts_on')->endsAt('ends_on')->exportValue($campaign))->toBe('2026-03-01 – 2026-03-31')
        ->and(DateRange::make('Doors', 'opens_at')->endsAt('closes_at')->withTime()->exportValue($campaign))->toBe('2026-03-01 09:30 –')
        ->and(DateRange::make('Valid', 'valid_from')->endsAt('valid_to')->exportValue(new Campaign))->toBeNull();
});

it('clears both columns when its condition hides it', function () {
    $resource = campaignWithFields([Text::make('Name'), DateRange::make('Season', 'starts_on')->endsAt('ends_on')->showWhen('name', 'x')->clearWhenHidden()]);
    $campaign = new Campaign(['name' => 'y', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31']);

    $resource->field('starts_on')?->clear($campaign);

    expect($campaign->getAttribute('starts_on'))->toBeNull()->and($campaign->getAttribute('ends_on'))->toBeNull();
});

it('can be a condition only for being filled', function () {
    $resource = campaignWithFields([DateRange::make('Season', 'starts_on')->endsAt('ends_on'), Text::make('Name')->showWhen(Condition::filled('starts_on'))]);

    expect($resource->hiddenAttributesFor(new Campaign))->toBe(['name'])
        ->and($resource->hiddenAttributesFor(new Campaign(['starts_on' => '2026-03-01', 'ends_on' => '2026-03-02'])))->toBe([]);
});

it('refuses another field on either of its columns', function (array $fields) {
    campaignWithFields([...$fields, DateRange::make('Season', 'starts_on')->endsAt('ends_on')])->flatFields();
})->with([
    'the first' => [fn () => [Date::make('Starts on', 'starts_on')]],
    'the last' => [fn () => [Date::make('Ends on', 'ends_on')]],
    'another range' => [fn () => [DateRange::make('Other', 'valid_from')->endsAt('ends_on')]],
])->throws(LogicException::class, 'field more than once');

it('refuses ranges it cannot store', function (Closure $configure) {
    $configure();
})->with([
    'no end column' => [fn () => campaignWithFields([DateRange::make('Season', 'starts_on')])->flatFields()],
    'one column twice' => [fn () => DateRange::make('Season', 'starts_on')->endsAt('starts_on')],
    'a limit that is no date' => [fn () => DateRange::make('Season', 'starts_on')->min('2026-13-01')],
    'a repeater' => [fn () => Repeater::make('Items')->fields([DateRange::make('Season', 'starts_on')->endsAt('ends_on')])],
    'translations' => [fn () => DateRange::make('Season', 'starts_on')->translatable()],
])->throws(LogicException::class);
