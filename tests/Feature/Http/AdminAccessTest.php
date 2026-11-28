<?php

use Sevak88\Admin\Facades\Admin;
use Sevak88\Admin\Tests\Fixtures\PostResource;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('returns 401 for guests', function () {
    configureHostApplication();

    getJson(route('admin.api.resources.index'))->assertUnauthorized();
});

it('returns 403 for users the gate refuses', function () {
    configureHostApplication();

    actingAs(User::named('outsider'), 'admin');

    getJson(route('admin.api.resources.index'))->assertForbidden();
});

it('redirects guests to the admin login page', function () {
    configureHostApplication();

    get('/admin-app/resources/posts')->assertRedirect('/admin-app/login');
});

it('does not accept users logged in to the host application', function () {
    configureHostApplication();

    actingAs(User::named('editor'), 'web');

    getJson(route('admin.api.resources.index'))->assertUnauthorized();
});

it('lets admin users in with the default gate', function () {
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk();
});

it('uses the admin guard as the request user', function () {
    configureHostApplication();
    $user = User::named('viewer');

    actingAs($user, 'admin');

    getJson(route('admin.api.resources.index'))->assertOk();

    expect(auth()->getDefaultDriver())->toBe('admin')
        ->and(request()->user()?->is($user))->toBeTrue();
});

it('denies other user models until the host defines the gate', function () {
    Admin::resources([PostResource::class]);

    actingAs(User::named('editor'), 'admin');

    getJson(route('admin.api.resources.index'))->assertForbidden();
});

it('allows users the gate accepts', function () {
    configureHostApplication();

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk();
});

it('returns 403 for a model without a policy', function () {
    Gate::define('viewAdmin', fn (): bool => true);
    Admin::resources([PostResource::class]);

    actingAs(User::named('editor'), 'admin');

    getJson(route('admin.api.records.index', 'posts'))->assertForbidden();
});
