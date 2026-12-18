<?php

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Dashboard;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\Actions;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Note;
use WebtopUs\Admin\Widgets\Period;
use WebtopUs\Admin\Widgets\Progress;
use WebtopUs\Admin\Widgets\RecordList;
use WebtopUs\Admin\Widgets\Table;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
    Date::setTestNow('2026-11-15 12:00:00');
});

class ContentDenyingPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}

class NoCreatePostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'posts';
    }

    public function deniedActions(): array
    {
        return [RecordAction::Create];
    }
}

it('lists the newest records with the first list columns, in the list shape', function () {
    $older = Post::factory()->create(['title' => 'Older', 'views' => 4]);
    $newer = Post::factory()->create(['title' => 'Newer', 'views' => 9]);
    actingAs(User::named('viewer'), 'admin');

    $data = RecordList::make('Latest posts')->resource(PostResource::class)->data([]);

    expect(array_column($data['columns'], 'attribute'))->toBe(['title', 'views'])
        ->and(array_column($data['records'], 'id'))->toBe([$newer->getKey(), $older->getKey()])
        ->and($data['records'][0]['fields'])->toBe(['title' => 'Newer', 'views' => 9])
        ->and($data['records'][0]['abilities'])->toBe(['view' => true, 'update' => false, 'delete' => false, 'restore' => false, 'force_delete' => false, 'duplicate' => false, 'audit' => false]);
});

it('orders, limits, narrows and picks the columns of a record list', function () {
    Post::factory()->create(['title' => 'Quiet', 'views' => 1]);
    Post::factory()->create(['title' => 'Busy', 'views' => 50]);
    Post::factory()->create(['title' => 'Busier', 'views' => 80]);
    Post::factory()->create(['title' => 'Hidden', 'views' => 99, 'is_archived' => true]);
    actingAs(User::named('viewer'), 'admin');

    $data = RecordList::make('Popular posts')
        ->resource(PostResource::class)
        ->orderBy('views')
        ->where(fn ($query) => $query->where('views', '>', 10))
        ->columns(['views'])
        ->limit(1)
        ->data([]);

    expect($data['records'])->toHaveCount(1)
        ->and($data['records'][0]['fields'])->toBe(['views' => 80])
        ->and(array_column($data['columns'], 'attribute'))->toBe(['views']);
});

it('refuses a column that the resource does not list', function () {
    RecordList::make('Posts')->resource(PostResource::class)->columns(['draft_token'])->data([]);
})->throws(LogicException::class, 'not a list column');

it('hides a record list from users who may not list its resource', function () {
    Gate::policy(Post::class, ContentDenyingPolicy::class);

    expect(RecordList::make('Posts')->resource(PostResource::class)->isVisibleTo(User::named('viewer')))->toBeFalse()
        ->and(RecordList::make('Posts')->isVisibleTo(User::named('editor')))->toBeFalse();
});

it('describes the list it links to', function () {
    expect(RecordList::make('Posts')->resource(PostResource::class)->withoutListLink()->meta())
        ->toBe(['resource' => 'posts', 'resource_label' => 'Posts', 'links_to_list' => false]);
});

it('shows progress against a target', function () {
    Post::factory()->create(['views' => 30, 'created_at' => now()->subDays(3)]);
    Post::factory()->create(['views' => 45, 'created_at' => now()->subDays(40)]);

    $progress = Progress::make('Views goal')->sum(PostResource::class, 'views')->target(120)->ranges(DateRange::MonthToDate, DateRange::AllTime);

    expect($progress->data([]))->toBe(['value' => 30, 'target' => 120, 'percent' => 25.0, 'range' => 'mtd'])
        ->and($progress->data(['range' => 'all'])['percent'])->toBe(62.5);
});

it('takes a progress target from a callback', function () {
    $data = Progress::make('Signups')
        ->value(fn (Period $period, DateRange $range): int => 300)
        ->target(fn (Period $period, DateRange $range): int => 200)
        ->data([]);

    expect($data['percent'])->toBe(150.0);
});

it('needs a progress target above zero', function () {
    Progress::make('Goal')->target(0);
})->throws(InvalidArgumentException::class);

it('needs a progress target before it has data', function () {
    Progress::make('Goal')->value(fn (): int => 1)->data([]);
})->throws(LogicException::class, 'needs target()');

it('sends only declared table columns, with scalar values', function () {
    $table = Table::make('Top products')
        ->columns(['name' => 'Product', 'sales' => 'Sales'])
        ->numeric('sales')
        ->currency('EUR')
        ->rows(fn (Period $period, DateRange $range): array => [
            ['name' => 'Lamp', 'sales' => 1200.5, 'cost' => 300],
            (object) ['name' => 'Desk', 'sales' => 980],
            ['name' => ['not', 'scalar']],
        ]);

    expect($table->data([]))->toBe([
        'rows' => [
            ['name' => 'Lamp', 'sales' => 1200.5],
            ['name' => 'Desk', 'sales' => 980],
            ['name' => null, 'sales' => null],
        ],
        'range' => 'all',
    ])->and($table->meta()['columns'])->toBe([
        ['key' => 'name', 'label' => 'Product', 'numeric' => false],
        ['key' => 'sales', 'label' => 'Sales', 'numeric' => true],
    ]);
});

it('sends at most the table row limit', function () {
    $rows = Table::make('Rows')->columns(['n' => 'N'])->rows(fn (): array => array_map(fn (int $n): array => ['n' => $n], range(1, 150)))->data([])['rows'];

    expect($rows)->toHaveCount(Table::MAX_ROWS);
});

it('refuses a numeric table column that is not declared', function () {
    Table::make('Rows')->columns(['n' => 'N'])->numeric('total')->meta();
})->throws(LogicException::class, 'has no such column');

it('needs table columns and rows', function () {
    Table::make('Rows')->columns(['n' => 'N'])->data([]);
})->throws(LogicException::class, 'needs columns() and rows()');

it('cleans note HTML with the rich text allow-list, and loads no data', function () {
    $note = Note::make('Welcome')->content('<p>Hello <strong>team</strong></p><script>alert(1)</script><img src="x">')->color('amber');

    expect($note->meta())->toBe(['html' => '<p>Hello <strong>team</strong></p>', 'color' => 'amber'])
        ->and($note->hasData())->toBeFalse()
        ->and($note->definition()['has_data'])->toBeFalse();
});

it('builds note HTML for the admin user', function () {
    expect(Note::make('Hello')->content(fn ($user): string => "<p>Hi {$user->name}</p>")->viewedBy(User::named('editor'))->meta()['html'])->toBe('<p>Hi editor</p>');
});

it('offers only the actions the user may take', function () {
    Admin::resources([PostResource::class]);
    $actions = Actions::make('Shortcuts')->create(PostResource::class)->list(PostResource::class)->link('Reports', '/reports', 'chart-line');

    $viewer = User::named('viewer');

    expect($actions->viewedBy($viewer)->meta()['items'])->toBe([
        ['label' => 'Posts', 'icon' => 'layout-grid', 'to' => ['type' => 'list', 'resource' => 'posts']],
        ['label' => 'Reports', 'icon' => 'chart-line', 'to' => ['type' => 'url', 'url' => '/reports']],
    ])->and($actions->isVisibleTo($viewer))->toBeTrue();

    expect($actions->viewedBy(User::named('editor'))->meta()['items'][0])->toBe(['label' => 'Create post', 'icon' => 'plus', 'to' => ['type' => 'create', 'resource' => 'posts']]);
});

it('leaves out create actions a resource denies', function () {
    app(WebtopUs\Admin\Admin::class)->resources([]);
    $admin = new WebtopUs\Admin\Admin(app());
    $admin->resources([NoCreatePostResource::class]);
    app()->instance(WebtopUs\Admin\Admin::class, $admin);

    expect(Actions::make('Shortcuts')->create(NoCreatePostResource::class)->viewedBy(User::named('editor'))->meta()['items'])->toBe([]);
});

it('hides an actions widget the user can use none of', function () {
    Gate::policy(Post::class, ContentDenyingPolicy::class);

    expect(Actions::make('Shortcuts')->list(PostResource::class)->isVisibleTo(User::named('viewer')))->toBeFalse();
});

it('refuses links and resources it cannot use', function (Closure $configure) {
    $configure();
})->with([
    'javascript link' => [fn () => Actions::make('Shortcuts')->link('Run', 'javascript:alert(1)')],
    'not a resource' => [fn () => Actions::make('Shortcuts')->create(Post::class)],
    'list limit' => [fn () => RecordList::make('Posts')->limit(26)],
    'direction' => [fn () => RecordList::make('Posts')->orderBy('views', 'sideways')],
    'no columns' => [fn () => RecordList::make('Posts')->columns([])],
    'note colour' => [fn () => Note::make('Hi')->color('pink')],
])->throws(InvalidArgumentException::class);

it('serves the new widgets through the dashboard, without a data request for text and actions', function () {
    Admin::dashboard(ContentDashboard::class);
    Post::factory()->create(['title' => 'First']);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.dashboard.show'))
        ->assertJsonPath('data.widgets.0.component', 'records')
        ->assertJsonPath('data.widgets.1.component', 'note')
        ->assertJsonPath('data.widgets.1.has_data', false)
        ->assertJsonPath('data.widgets.1.meta.html', '<p>Read me</p>');

    getJson(route('admin.api.dashboard.widgets.show', 'latest-posts'))
        ->assertOk()
        ->assertJsonPath('data.records.0.fields.title', 'First')
        ->assertJsonMissingPath('data.records.0.fields.draft_token');
});

class ContentDashboard extends Dashboard
{
    public function widgets(): array
    {
        return [
            RecordList::make('Latest posts')->resource(PostResource::class),
            Note::make('Notes')->content('<p>Read me</p>'),
        ];
    }
}
