<?php

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductResource;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\Breakdown;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Period;
use WebtopUs\Admin\Widgets\Trend;
use WebtopUs\Admin\Widgets\TrendUnit;

beforeEach(function () {
    configureCatalog();
    Date::setTestNow('2026-11-15 12:00:00');
});

function createChartPost(string $date, array $attributes = []): Post
{
    return Post::factory()->create(['created_at' => $date, ...$attributes]);
}

/**
 * Insert a product without its enum cast, so tests can group by any status text.
 */
function insertChartProduct(?string $status, float $price = 10, string $date = '2026-11-14 10:00:00'): void
{
    DB::table('products')->insert(['name' => 'Lamp', 'in_stock' => true, 'status' => $status, 'price' => $price, 'created_at' => $date, 'updated_at' => $date]);
}

class ChartDenyingPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}

it('counts records per day, fills empty days and compares the total', function () {
    createChartPost('2026-11-10 09:00:00');
    createChartPost('2026-11-10 18:00:00');
    createChartPost('2026-11-14 08:00:00');
    createChartPost('2026-11-03 08:00:00');

    $data = Trend::make('Posts')->count(PostResource::class)->ranges(DateRange::Last7Days)->data([]);

    expect($data)->toBe([
        'labels' => ['2026-11-08', '2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14', '2026-11-15'],
        'values' => [0, 0, 2, 0, 0, 0, 1, 0],
        'unit' => 'day',
        'total' => 3,
        'previous_total' => 1,
        'change' => 200.0,
        'range' => '7d',
    ]);
});

it('groups weeks from Monday', function () {
    createChartPost('2026-11-09 08:00:00');
    createChartPost('2026-11-15 08:00:00');
    createChartPost('2026-11-08 08:00:00');

    $data = Trend::make('Posts')->count(PostResource::class)->ranges(DateRange::Last90Days)->data([]);

    expect($data['unit'])->toBe('week')
        ->and(array_slice($data['labels'], -2))->toBe(['2026-11-02', '2026-11-09'])
        ->and(array_slice($data['values'], -2))->toBe([1, 2]);
});

it('groups hours for today', function () {
    createChartPost('2026-11-15 09:30:00');

    $data = Trend::make('Posts')->count(PostResource::class)->ranges(DateRange::Today)->data([]);

    expect($data['unit'])->toBe('hour')
        ->and($data['labels'])->toHaveCount(13)
        ->and($data['labels'][9])->toBe('2026-11-15 09:00:00')
        ->and($data['values'][9])->toBe(1);
});

it('starts all time at the month of the first record', function () {
    createChartPost('2026-09-20 08:00:00');
    createChartPost('2026-11-01 08:00:00');

    $data = Trend::make('Posts')->count(PostResource::class)->data([]);

    expect($data)->toMatchArray([
        'labels' => ['2026-09-01', '2026-10-01', '2026-11-01'],
        'values' => [1, 0, 1],
        'unit' => 'month',
        'total' => 2,
        'previous_total' => null,
        'change' => null,
    ]);
});

it('shows no points for all time without records', function () {
    expect(Trend::make('Posts')->count(PostResource::class)->data([]))->toMatchArray(['labels' => [], 'values' => [], 'total' => 0]);
});

it('moves to a larger unit when a range would have too many points', function () {
    $data = Trend::make('Posts')->count(PostResource::class)->unit(TrendUnit::Hour)->ranges(DateRange::Last365Days)->data([]);

    expect($data['unit'])->toBe('day')->and(count($data['labels']))->toBeLessThanOrEqual(Trend::MAX_POINTS);
});

it('keeps the latest points when all time spans too many', function () {
    createChartPost('2024-01-01 08:00:00');

    $data = Trend::make('Posts')->count(PostResource::class)->unit(TrendUnit::Day)->data([]);

    expect($data['labels'])->toHaveCount(Trend::MAX_POINTS)
        ->and(end($data['labels']))->toBe('2026-11-15');
});

it('counts only records inside the resource query', function () {
    createChartPost('2026-11-14 08:00:00');
    createChartPost('2026-11-14 08:00:00', ['is_archived' => true]);

    expect(Trend::make('Posts')->count(PostResource::class)->ranges(DateRange::Last7Days)->data([])['total'])->toBe(1);
});

it('leaves empty steps of an average as gaps, without a total', function () {
    insertChartProduct('live', 10, '2026-11-14 10:00:00');
    insertChartProduct('live', 15, '2026-11-14 11:00:00');

    $trend = Trend::make('Average price')->average(ProductResource::class, 'price')->ranges(DateRange::Last7Days);
    $data = $trend->data([]);

    expect($data['values'][6])->toEqual(12.5)
        ->and($data['values'][0])->toBeNull()
        ->and($data['total'])->toBeNull()
        ->and($trend->meta()['shows_total'])->toBeFalse();
});

it('fills a value callback keyed by step', function () {
    $trend = Trend::make('Visits')
        ->value(fn (Period $period, TrendUnit $unit): array => $period->includesEnd ? ['2026-11-10' => 4, '2026-11-15' => '2.5'] : ['2026-11-02' => 13])
        ->ranges(DateRange::Last7Days);

    expect($trend->data([]))->toMatchArray([
        'values' => [0, 0, 4, 0, 0, 0, 0, 2.5],
        'total' => 6.5,
        'previous_total' => 13,
        'change' => -50.0,
    ]);
});

it('describes its chart', function () {
    $meta = Trend::make('Posts')->count(PostResource::class)->bars()->color('green')->currency('usd')->lowerIsBetter()->meta();

    expect($meta)->toMatchArray(['chart' => 'bar', 'color' => 'green', 'shows_total' => true, 'lower_is_better' => true, 'format' => 'currency', 'currency' => 'USD'])
        ->and(Trend::make('Posts')->area()->withoutTotal()->value(fn (): array => [])->meta())->toMatchArray(['chart' => 'area', 'shows_total' => false]);
});

it('refuses a database it cannot group dates on', function () {
    TrendUnit::Day->sql('sqlsrv', '"created_at"');
})->throws(LogicException::class, 'Use value() to compute the points');

it('writes date grouping for every supported database', function (string $driver) {
    foreach (TrendUnit::cases() as $unit) {
        expect($unit->sql($driver, '"created_at"'))->toContain('"created_at"');
    }
})->with(TrendUnit::DRIVERS);

it('splits a count by a column, largest first, with enum labels and colours', function () {
    insertChartProduct('live');
    insertChartProduct('live');
    insertChartProduct('draft');
    insertChartProduct(null);

    $data = Breakdown::make('Products by status')
        ->count(ProductResource::class)
        ->groupBy('status')
        ->enum(ProductStatus::class)
        ->colors(['live' => 'green'])
        ->data([]);

    expect($data)->toBe([
        'segments' => [
            ['key' => 'live', 'label' => 'Live', 'value' => 2, 'color' => 'green'],
            ['key' => 'draft', 'label' => 'Draft', 'value' => 1, 'color' => null],
            ['key' => null, 'label' => 'None', 'value' => 1, 'color' => 'gray'],
        ],
        'total' => 4,
        'range' => 'all',
    ]);
});

it('adds the groups past the limit together as Other', function () {
    insertChartProduct('a', 1);
    insertChartProduct('a', 1);
    insertChartProduct('b', 1);
    insertChartProduct('c', 1);

    $segments = Breakdown::make('Products')->sum(ProductResource::class, 'price')->groupBy('status')->limit(1)->data([])['segments'];

    expect($segments)->toBe([
        ['key' => 'a', 'label' => 'a', 'value' => 2, 'color' => null],
        ['key' => Breakdown::OTHER_KEY, 'label' => 'Other', 'value' => 2, 'color' => 'gray'],
    ]);
});

it('names groups with a callback that receives the keys shown', function () {
    insertChartProduct('live');
    insertChartProduct('live');
    insertChartProduct(null);

    $received = null;

    $segments = Breakdown::make('Products')
        ->count(ProductResource::class)
        ->groupBy('status')
        ->labels(function (array $keys) use (&$received): array {
            $received = $keys;

            return ['live' => 'On sale'];
        })
        ->data([])['segments'];

    expect($received)->toBe(['live'])->and($segments[0]['label'])->toBe('On sale');
});

it('filters a breakdown by the chosen range', function () {
    insertChartProduct('live', 10, '2026-11-14 10:00:00');
    insertChartProduct('live', 10, '2026-10-01 10:00:00');

    $breakdown = Breakdown::make('Products')->count(ProductResource::class)->groupBy('status')->ranges(DateRange::Last7Days, DateRange::AllTime);

    expect($breakdown->data([])['total'])->toBe(1)
        ->and($breakdown->data(['range' => 'all'])['total'])->toBe(2);
});

it('takes groups from a value callback', function () {
    $data = Breakdown::make('Sources')->value(fn (Period $period, DateRange $range): array => ['search' => 3, 'email' => '7'])->data([]);

    expect(array_column($data['segments'], 'key'))->toBe(['email', 'search'])->and($data['total'])->toBe(10);
});

it('has no total or Other group for an average', function () {
    insertChartProduct('a', 10);
    insertChartProduct('b', 20);

    $data = Breakdown::make('Prices')->average(ProductResource::class, 'price')->groupBy('status')->limit(1)->data([]);

    expect($data['segments'])->toHaveCount(1)->and($data['total'])->toBeNull();
});

it('needs a column to group an aggregate by', function () {
    Breakdown::make('Products')->count(ProductResource::class)->data([]);
})->throws(LogicException::class, 'needs groupBy()');

it('refuses chart settings outside their limits', function (Closure $configure) {
    $configure();
})->with([
    'breakdown colour' => [fn () => Breakdown::make('Products')->colors(['live' => 'pink'])],
    'no groups' => [fn () => Breakdown::make('Products')->limit(0)],
    'too many groups' => [fn () => Breakdown::make('Products')->limit(Breakdown::MAX_GROUPS + 1)],
    'not an enum' => [fn () => Breakdown::make('Products')->enum(Product::class)],
    'trend colour' => [fn () => Trend::make('Posts')->color('pink')],
    'not a resource' => [fn () => Trend::make('Posts')->count(Post::class)],
])->throws(InvalidArgumentException::class);

it('hides charts over a resource the user may not list', function () {
    Gate::policy(Product::class, ChartDenyingPolicy::class);
    $viewer = User::named('viewer');

    expect(Breakdown::make('Products')->count(ProductResource::class)->groupBy('status')->isVisibleTo($viewer))->toBeFalse()
        ->and(Trend::make('Products')->count(ProductResource::class)->isVisibleTo($viewer))->toBeFalse()
        ->and(Trend::make('Posts')->count(PostResource::class)->isVisibleTo($viewer))->toBeTrue();
});
