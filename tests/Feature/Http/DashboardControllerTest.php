<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use WebtopUs\Admin\Dashboard;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\MetricsDashboard;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\Breakdown;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Metric;
use WebtopUs\Admin\Widgets\Trend;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
    Admin::dashboard(MetricsDashboard::class);
    Date::setTestNow('2026-11-15 12:00:00');
});

class DashboardDenyingPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}

it('returns 401 to guests', function () {
    getJson(route('admin.api.dashboard.show'))->assertUnauthorized();
    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertUnauthorized();
});

it('returns 403 to users the admin gate refuses', function () {
    actingAs(User::named('outsider'), 'admin');

    getJson(route('admin.api.dashboard.show'))->assertForbidden();
});

it('describes the widgets the user may see, in order', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.show'))
        ->assertOk()
        ->assertJsonCount(3, 'data.widgets')
        ->assertJsonPath('data.widgets.0', [
            'key' => 'posts',
            'label' => 'Posts',
            'component' => 'metric',
            'width' => '1/4',
            'help' => 'Posts that are not archived.',
            'icon' => 'file-text',
            'refresh_seconds' => null,
            'has_data' => true,
            'meta' => [
                'ranges' => [
                    ['value' => '7d', 'label' => 'Last 7 days'],
                    ['value' => '30d', 'label' => 'Last 30 days'],
                    ['value' => 'all', 'label' => 'All time'],
                ],
                'default_range' => '7d',
                'compared' => true,
                'lower_is_better' => false,
                'format' => 'number',
                'currency' => null,
                'decimals' => null,
                'prefix' => null,
                'suffix' => null,
                'color' => 'blue',
                'link' => ['type' => 'resource', 'resource' => 'posts'],
            ],
        ])
        ->assertJsonPath('data.widgets.1.key', 'total-views')
        ->assertJsonPath('data.widgets.2.meta.format', 'currency')
        ->assertJsonPath('data.widgets.2.meta.currency', 'EUR')
        ->assertJsonPath('data.widgets.2.meta.link', ['type' => 'url', 'url' => '/reports'])
        ->assertJsonPath('data.widgets.2.width', '1/2');
});

it('shows a widget only to the users its canSee callback accepts', function () {
    actingAs(User::named('editor'), 'admin');

    getJson(route('admin.api.dashboard.show'))->assertJsonPath('data.widgets.3.key', 'editor-notes');
    getJson(route('admin.api.dashboard.widgets.show', 'editor-notes'))->assertOk()->assertJsonPath('data.value', 7);
});

it('returns 404 for a widget the user may not see', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'editor-notes'))->assertNotFound();
});

it('returns 404 for an unknown widget', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'unknown'))->assertNotFound();
});

it('hides metrics over a resource the user may not list, and their links', function () {
    Gate::policy(Post::class, DashboardDenyingPolicy::class);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.show'))
        ->assertJsonCount(1, 'data.widgets')
        ->assertJsonPath('data.widgets.0.key', 'revenue');

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertNotFound();
});

it('counts records in the chosen range and compares them with the previous one', function () {
    Post::factory()->count(3)->create(['created_at' => now()->subDays(2)]);
    Post::factory()->count(2)->create(['created_at' => now()->subDays(10)]);
    Post::factory()->create(['created_at' => now()->subDays(40)]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))
        ->assertOk()
        ->assertExactJson(['data' => ['value' => 3, 'previous' => 2, 'change' => 50, 'range' => '7d']]);

    getJson(route('admin.api.dashboard.widgets.show', ['posts', 'range' => '30d']))
        ->assertJsonPath('data.value', 5)
        ->assertJsonPath('data.previous', 1)
        ->assertJsonPath('data.change', 400);

    getJson(route('admin.api.dashboard.widgets.show', ['posts', 'range' => 'all']))
        ->assertExactJson(['data' => ['value' => 6, 'previous' => null, 'change' => null, 'range' => 'all']]);
});

it('counts only records inside the resource query', function () {
    Post::factory()->create(['created_at' => now()->subDay()]);
    Post::factory()->create(['created_at' => now()->subDay(), 'is_archived' => true]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertJsonPath('data.value', 1);
});

it('leaves out records dated in the future', function () {
    Post::factory()->create(['created_at' => now()->addDay()]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertJsonPath('data.value', 0);
});

it('refuses a range the metric does not offer', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', ['posts', 'range' => 'ytd']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('range');
});

it('sums a column without comparing', function () {
    Post::factory()->create(['views' => 40]);
    Post::factory()->create(['views' => 2]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'total-views'))
        ->assertExactJson(['data' => ['value' => 42, 'previous' => null, 'change' => null, 'range' => 'all']]);
});

it('sums no records as zero', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'total-views'))->assertJsonPath('data.value', 0);
});

it('computes a value callback for the current and the previous period', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'revenue'))
        ->assertExactJson(['data' => ['value' => 150.5, 'previous' => 100, 'change' => 50.5, 'range' => 'mtd']]);
});

it('caches data per user and per range', function () {
    Admin::dashboard(CachedDashboard::class);
    $viewer = User::named('viewer');

    actingAs($viewer, 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'cached'))->assertJsonPath('data.value', 1);
    getJson(route('admin.api.dashboard.widgets.show', 'cached'))->assertJsonPath('data.value', 1);
    getJson(route('admin.api.dashboard.widgets.show', ['cached', 'range' => '7d']))->assertJsonPath('data.value', 2);

    actingAs(User::named('editor'), 'admin');

    getJson(route('admin.api.dashboard.widgets.show', 'cached'))->assertJsonPath('data.value', 3);

    Cache::flush();
});

it('serves an empty dashboard when the host defines none', function () {
    config()->set('admin.resources.path', null);
    app()->forgetInstance(WebtopUs\Admin\Admin::class);
    Admin::clearResolvedInstances();

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.show'))->assertOk()->assertExactJson(['data' => ['widgets' => []]]);
});

class CachedDashboard extends Dashboard
{
    public static int $calls = 0;

    public function widgets(): array
    {
        return [
            Metric::make('Cached')
                ->value(fn (): int => ++self::$calls)
                ->ranges(DateRange::AllTime, DateRange::Last7Days)
                ->withoutComparison()
                ->cacheFor(60),
        ];
    }
}

it('serves chart widgets through the dashboard endpoints', function () {
    Admin::dashboard(ChartsDashboard::class);
    Post::factory()->create(['created_at' => now()->subDays(2), 'views' => 5]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.show'))
        ->assertJsonPath('data.widgets.0.component', 'trend')
        ->assertJsonPath('data.widgets.0.width', '1/2')
        ->assertJsonPath('data.widgets.0.meta.chart', 'area')
        ->assertJsonPath('data.widgets.1.component', 'breakdown')
        ->assertJsonPath('data.widgets.1.width', '1/3')
        ->assertJsonPath('data.widgets.1.meta.chart', 'donut');

    getJson(route('admin.api.dashboard.widgets.show', ['posts-per-day', 'range' => '7d']))
        ->assertOk()
        ->assertJsonPath('data.unit', 'day')
        ->assertJsonPath('data.total', 1)
        ->assertJsonCount(8, 'data.labels');

    getJson(route('admin.api.dashboard.widgets.show', ['posts-per-day', 'range' => 'ytd']))->assertUnprocessable();

    getJson(route('admin.api.dashboard.widgets.show', 'posts-by-views'))
        ->assertOk()
        ->assertJsonPath('data.segments.0', ['key' => 5, 'label' => '5', 'value' => 1, 'color' => null])
        ->assertJsonPath('data.total', 1);
});

class ChartsDashboard extends Dashboard
{
    public function widgets(): array
    {
        return [
            Trend::make('Posts per day')
                ->count(PostResource::class)
                ->ranges(DateRange::Last7Days, DateRange::Last30Days)
                ->area(),
            Breakdown::make('Posts by views')
                ->count(PostResource::class)
                ->groupBy('views'),
        ];
    }
}
