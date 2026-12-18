<?php

use Carbon\CarbonImmutable;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Dashboard;
use WebtopUs\Admin\Tests\Fixtures\Discovery\Dashboard as DiscoveredDashboard;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Metric;

it('takes its key from the label, or from the second argument', function () {
    expect(Metric::make('New Orders')->key)->toBe('new-orders')
        ->and(Metric::make('Orders', 'orders_today')->key)->toBe('orders_today');
});

it('refuses a key that is not a slug', function (string $label, ?string $key) {
    Metric::make($label, $key);
})->with([
    'empty label' => ['!!!', null],
    'spaces' => ['Orders', 'new orders'],
    'path' => ['Orders', '../orders'],
])->throws(InvalidArgumentException::class);

it('refuses settings outside their limits', function (Closure $configure) {
    $configure(Metric::make('Orders'));
})->with([
    'width' => [fn (Metric $metric) => $metric->width('1/5')],
    'cache' => [fn (Metric $metric) => $metric->cacheFor(0)],
    'refresh' => [fn (Metric $metric) => $metric->refreshEvery(5)],
    'currency' => [fn (Metric $metric) => $metric->currency('euro')],
    'decimals' => [fn (Metric $metric) => $metric->decimals(5)],
    'colour' => [fn (Metric $metric) => $metric->color('pink')],
    'no ranges' => [fn (Metric $metric) => $metric->ranges()],
    'javascript link' => [fn (Metric $metric) => $metric->link('javascript:alert(1)')],
    'protocol-relative link' => [fn (Metric $metric) => $metric->link('//example.test')],
    'not a resource' => [fn (Metric $metric) => $metric->count(Post::class)],
])->throws(InvalidArgumentException::class);

it('accepts relative and web links', function (string $link) {
    expect(Metric::make('Orders')->link($link)->meta()['link'])->toBe(['type' => 'url', 'url' => $link]);
})->with(['/reports', 'https://example.test/stats', 'HTTP://example.test']);

it('needs a source for its value', function () {
    Metric::make('Orders')->data([]);
})->throws(LogicException::class, 'needs count(), sum(), average(), min(), max() or value()');

it('starts on the default range when it is offered, and on the first otherwise', function () {
    $metric = Metric::make('Orders')->ranges(DateRange::Last7Days, DateRange::Last30Days);

    expect($metric->meta()['default_range'])->toBe('7d')
        ->and($metric->defaultRange(DateRange::Last30Days)->meta()['default_range'])->toBe('30d')
        ->and($metric->defaultRange(DateRange::YearToDate)->meta()['default_range'])->toBe('7d');
});

it('shows all time when it offers no ranges', function () {
    $metric = Metric::make('Orders')->value(fn (): int => 3);

    expect($metric->meta()['ranges'])->toBe([])
        ->and($metric->dataRules()['range'][1]->__toString())->toBe('in:"all"')
        ->and($metric->data([]))->toBe(['value' => 3, 'previous' => null, 'change' => null, 'range' => 'all']);
});

it('reports no change when the previous period is zero', function () {
    $metric = Metric::make('Orders')->value(fn ($period) => $period->includesEnd ? 5 : 0)->ranges(DateRange::Last7Days);

    expect($metric->data([]))->toMatchArray(['value' => 5, 'previous' => 0, 'change' => null]);
});

it('reads aggregates as numbers', function () {
    configureHostApplication();
    Post::factory()->create(['views' => 3]);
    Post::factory()->create(['views' => 4]);

    expect(Metric::make('Average')->average(PostResource::class, 'views')->data([])['value'])->toEqual(3.5)
        ->and(Metric::make('Most')->max(PostResource::class, 'views')->data([])['value'])->toBe(4)
        ->and(Metric::make('Least')->min(PostResource::class, 'views')->data([])['value'])->toBe(3);
});

it('compares ranges to date with the same part of the period before', function () {
    $now = CarbonImmutable::parse('2026-03-31 10:00:00');

    $month = DateRange::MonthToDate->previousPeriod($now);
    $year = DateRange::YearToDate->previousPeriod($now);
    $week = DateRange::Last7Days->previousPeriod($now);

    expect($month?->start?->toDateTimeString())->toBe('2026-02-01 00:00:00')
        ->and($month?->end->toDateTimeString())->toBe('2026-02-28 10:00:00')
        ->and($year?->start?->toDateTimeString())->toBe('2025-01-01 00:00:00')
        ->and($year?->end->toDateTimeString())->toBe('2025-03-31 10:00:00')
        ->and($week?->start?->toDateTimeString())->toBe('2026-03-17 10:00:00')
        ->and($week?->end->toDateTimeString())->toBe('2026-03-24 10:00:00')
        ->and($week?->includesEnd)->toBeFalse()
        ->and(DateRange::AllTime->previousPeriod($now))->toBeNull();
});

it('refuses two widgets with one key', function () {
    $dashboard = new class extends Dashboard
    {
        public function widgets(): array
        {
            return [Metric::make('Orders')->value(fn (): int => 1), Metric::make('Orders')->value(fn (): int => 2)];
        }
    };

    $dashboard->widgetsFor(User::named('viewer'));
})->throws(LogicException::class, 'two widgets with the key [orders]');

it('finds the dashboard in the resources directory', function () {
    config()->set('admin.resources.path', __DIR__.'/../../Fixtures/Discovery');
    config()->set('admin.resources.namespace', 'WebtopUs\\Admin\\Tests\\Fixtures\\Discovery');

    expect(app(Admin::class)->currentDashboard())->toBeInstanceOf(DiscoveredDashboard::class);
});

it('prefers a registered dashboard to a discovered one', function () {
    config()->set('admin.resources.path', __DIR__.'/../../Fixtures/Discovery');
    config()->set('admin.resources.namespace', 'WebtopUs\\Admin\\Tests\\Fixtures\\Discovery');

    $dashboard = app(Admin::class)->dashboard(Dashboard::class)->currentDashboard();

    expect($dashboard)->not->toBeInstanceOf(DiscoveredDashboard::class)->and($dashboard->widgets())->toBe([]);
});

it('refuses a dashboard class that does not extend Dashboard', function () {
    app(Admin::class)->dashboard(Post::class);
})->throws(InvalidArgumentException::class);
