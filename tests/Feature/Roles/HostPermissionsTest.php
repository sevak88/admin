<?php

use WebtopUs\Admin\Dashboard;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Widgets\Metric;
use WebtopUs\Admin\Widgets\RecordList;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    config()->set('admin.roles.enabled', true);
    Admin::resources([PostResource::class]);
    Admin::permission('reports.view', fn (): string => 'View reports');
});

class ReportsDashboard extends Dashboard
{
    public function widgets(): array
    {
        return [
            Metric::make('Posts')->count(PostResource::class)->permission('reports.view'),
            RecordList::make('Latest posts')->resource(PostResource::class)->permission('reports.view'),
            Metric::make('All posts')->count(PostResource::class),
        ];
    }
}

it('lists a host permission with the global ones, with its label', function () {
    $global = collect(Roles::catalogue())->firstWhere('key', 'global');

    expect(array_column($global['permissions'], 'label', 'key'))->toMatchArray(['reports.view' => 'View reports'])
        ->and(Roles::permissionNames())->toContain('reports.view');
});

it('lets a role grant a host permission from the Roles screen', function () {
    $admin = createAdminUser();
    giveRole($admin, isSuper: true);
    actingAs($admin, 'admin');

    postJson(route('admin.api.records.store', 'admin-roles'), [
        'name' => 'Reporters',
        'permissions' => ['reports.view'],
    ])->assertCreated();

    expect(AdminRole::query()->where('name', 'Reporters')->sole()->permissionNames())->toBe(['reports.view']);
});

it('checks a host permission against the roles, and allows it while roles are off', function () {
    $reporter = createAdminUser('reporter@example.test');
    giveRole($reporter, ['reports.view']);
    $other = createAdminUser('other@example.test');
    giveRole($other, ['posts.view']);
    $super = createAdminUser('super@example.test');
    giveRole($super, isSuper: true);

    expect(Roles::permits($reporter, 'reports.view'))->toBeTrue()
        ->and(Roles::permits($other, 'reports.view'))->toBeFalse()
        ->and(Roles::permits($super, 'reports.view'))->toBeTrue();

    config()->set('admin.roles.enabled', false);

    expect(Roles::permits($other, 'reports.view'))->toBeTrue();
});

it('refuses a permission name that is not two slugs, names a resource ability or is built in', function (string $name) {
    Admin::permission($name, 'Label');
})->throws(InvalidArgumentException::class)->with([
    'no dot' => ['reports'],
    'capitals' => ['Reports.view-all'],
    'file library' => [Roles::MANAGE_FILES],
    'dashboard' => [Roles::VIEW_DASHBOARD],
]);

it('refuses a host permission that a resource already grants', function () {
    Admin::permission('posts.view', 'Read posts');

    Roles::catalogue();
})->throws(LogicException::class);

it('refuses a widget permission that was never declared', function () {
    Metric::make('Posts')->count(PostResource::class)->permission('reports.export');
})->throws(InvalidArgumentException::class);

it('shows widgets with a permission to roles that hold it, without view permission on the resource', function () {
    Admin::dashboard(ReportsDashboard::class);
    Post::factory()->count(2)->create();
    Post::factory()->create(['is_archived' => true]);
    $reporter = createAdminUser();
    giveRole($reporter, ['reports.view']);
    actingAs($reporter, 'admin');

    expect(getJson(route('admin.api.dashboard.show'))->assertOk()->json('data.widgets.*.key'))->toBe(['posts', 'latest-posts']);

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertOk()->assertJsonPath('data.value', 2);
    getJson(route('admin.api.dashboard.widgets.show', 'all-posts'))->assertNotFound();
    getJson(route('admin.api.records.index', 'posts'))->assertForbidden();
});

it('hides widgets with a permission from roles without it, even with view permission on the resource', function () {
    Admin::dashboard(ReportsDashboard::class);
    $viewer = createAdminUser();
    giveRole($viewer, ['posts.view']);
    actingAs($viewer, 'admin');

    expect(getJson(route('admin.api.dashboard.show'))->assertOk()->json('data.widgets.*.key'))->toBe(['all-posts']);

    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertNotFound();
});

it('falls back to the resource check for widgets with a permission while roles are off', function () {
    config()->set('admin.roles.enabled', false);
    configureHostApplication();
    Admin::dashboard(ReportsDashboard::class);

    actingAs(User::named('viewer'), 'admin');
    expect(getJson(route('admin.api.dashboard.show'))->assertOk()->json('data.widgets.*.key'))->toBe(['posts', 'latest-posts', 'all-posts']);
});
