<?php

use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\MetricsDashboard;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    config()->set('admin.roles.enabled', true);
    config()->set('admin.roles.dashboard_permission', true);
    Admin::resources([PostResource::class]);
    Admin::dashboard(MetricsDashboard::class);
});

it('offers View the dashboard on the Roles screen only while the dashboard needs it', function () {
    expect(Roles::permissionNames())->toContain(Roles::VIEW_DASHBOARD);

    config()->set('admin.roles.dashboard_permission', false);

    expect(Roles::permissionNames())->not->toContain(Roles::VIEW_DASHBOARD);
});

it('hides the dashboard from roles without View the dashboard', function () {
    $admin = createAdminUser();
    giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');

    getJson(route('admin.api.dashboard.show'))->assertForbidden();
    getJson(route('admin.api.dashboard.widgets.show', 'posts'))->assertNotFound();
    get(route('admin.app'))->assertOk()->assertViewHas('config.dashboard', false);
});

it('shows the dashboard to roles with View the dashboard, and to super admins', function (bool $isSuper) {
    $admin = createAdminUser();
    giveRole($admin, $isSuper ? [] : [Roles::VIEW_DASHBOARD, 'posts.view'], isSuper: $isSuper);
    actingAs($admin, 'admin');

    expect(getJson(route('admin.api.dashboard.show'))->assertOk()->json('data.widgets.*.key'))->toContain('posts');
    get(route('admin.app'))->assertOk()->assertViewHas('config.dashboard', true);
})->with(['role' => [false], 'super admin' => [true]]);

it('still checks each widget on a dashboard the role may open', function () {
    $admin = createAdminUser();
    giveRole($admin, [Roles::VIEW_DASHBOARD]);
    actingAs($admin, 'admin');

    expect(getJson(route('admin.api.dashboard.show'))->assertOk()->json('data.widgets.*.key'))->not->toContain('posts');
});

it('shows the dashboard to every admin while the setting or roles are off', function (string $setting) {
    config()->set($setting, false);
    $admin = createAdminUser();
    giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');

    getJson(route('admin.api.dashboard.show'))->assertOk();
    get(route('admin.app'))->assertOk()->assertViewHas('config.dashboard', true);
})->with(['admin.roles.dashboard_permission', 'admin.roles.enabled']);
