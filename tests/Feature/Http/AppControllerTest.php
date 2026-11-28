<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Sevak88\Admin\AdminServiceProvider;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();

    File::ensureDirectoryExists(public_path('vendor/admin'));
    File::put(public_path('vendor/admin/admin.js'), 'console.log("admin");');
});

afterEach(function () {
    File::deleteDirectory(public_path('vendor/admin'));
});

it('returns 401 for guests', function () {
    getJson(route('admin.app'))->assertUnauthorized();
});

it('returns 403 for users the gate refuses', function () {
    actingAs(User::named('outsider'), 'admin');

    get(route('admin.app'))->assertForbidden();
});

it('serves the application with versioned assets', function () {
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))
        ->assertOk()
        ->assertSee('id="admin"', false)
        ->assertSee('vendor/admin/admin.js?v='.md5_file(public_path('vendor/admin/admin.js')), false);
});

it('passes the frontend its paths and CSRF token', function () {
    config()->set('app.name', 'Backoffice');
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))
        ->assertViewHas('config.appName', 'Backoffice')
        ->assertViewHas('config.basePath', '/admin-app')
        ->assertViewHas('config.apiBase', '/admin-app/api')
        ->assertViewHas('config.csrfToken', csrf_token());
});

it('passes the frontend the brand logos', function () {
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))
        ->assertViewHas('config.logoUrl', null)
        ->assertViewHas('config.darkLogoUrl', null);

    config()->set('admin.brand.logo', 'images/logo.svg');
    config()->set('admin.brand.logo_dark', 'images/logo-dark.svg');

    get(route('admin.app'))
        ->assertViewHas('config.logoUrl', asset('images/logo.svg'))
        ->assertViewHas('config.darkLogoUrl', asset('images/logo-dark.svg'));
});

it('passes the frontend a versioned URL for each editor only when its asset exists', function () {
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertViewHas('config.editorUrls', ['tiptap' => null, 'quill' => null, 'suneditor' => null]);

    File::put(public_path('vendor/admin/admin-editor.js'), 'editor');
    File::put(public_path('vendor/admin/admin-editor-quill.js'), 'quill');

    get(route('admin.app'))->assertViewHas('config.editorUrls', [
        'tiptap' => asset('vendor/admin/admin-editor.js').'?v='.md5_file(public_path('vendor/admin/admin-editor.js')),
        'quill' => asset('vendor/admin/admin-editor-quill.js').'?v='.md5_file(public_path('vendor/admin/admin-editor-quill.js')),
        'suneditor' => null,
    ]);
});

it('passes the frontend a versioned charts URL only when the charts asset exists', function () {
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertViewHas('config.chartsUrl', null);

    File::put(public_path('vendor/admin/admin-charts.js'), 'charts');

    get(route('admin.app'))->assertViewHas('config.chartsUrl', asset('vendor/admin/admin-charts.js').'?v='.md5_file(public_path('vendor/admin/admin-charts.js')));
});

it('passes the frontend the content locales', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);
    actingAs(User::named('viewer'), 'admin');
    app()->setLocale('hy');

    get(route('admin.app'))
        ->assertViewHas('config.contentLocales', ['en' => 'English', 'hy' => 'Armenian'])
        ->assertViewHas('config.contentLocale', 'hy')
        ->assertViewHas('config.mainContentLocale', 'en');
});

it('serves the application for deep links', function () {
    actingAs(User::named('viewer'), 'admin');

    get('/admin-app/resources/posts/records/1/edit')->assertOk()->assertSee('id="admin"', false);
});

it('returns 404 instead of the application for unknown API paths', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson('/admin-app/api/unknown')->assertNotFound();
});

it('prefixes every admin route with the configured path', function () {
    $adminRoutes = collect(Route::getRoutes()->getRoutesByName())
        ->filter(fn ($route, string $name): bool => str_starts_with($name, 'admin.'));

    expect($adminRoutes)->not->toBeEmpty();

    $adminRoutes->each(fn ($route) => expect($route->uri())->toStartWith('admin-app'));
});

it('escapes the user name in the page', function () {
    actingAs(User::named('</script><script>alert(1)</script>'), 'admin');

    get(route('admin.app'))
        ->assertOk()
        ->assertDontSee('</script><script>alert(1)', false);
});

it('tells the developer how to publish missing assets', function () {
    File::deleteDirectory(public_path('vendor/admin'));
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))
        ->assertOk()
        ->assertSee('php artisan vendor:publish --tag=admin-assets')
        ->assertDontSee('id="admin"', false);
});

it('publishes the compiled assets under the admin-assets tag', function () {
    $publishedPaths = ServiceProvider::pathsToPublish(AdminServiceProvider::class, 'admin-assets');

    expect(array_values($publishedPaths))->toBe([public_path('vendor/admin')]);
});

it('applies the saved theme before the styles load', function () {
    actingAs(User::named('viewer'), 'admin');

    $content = get(route('admin.app'))->getContent();

    expect(strpos($content, 'window.AdminTheme'))->toBeLessThan(strpos($content, 'admin.css'));
});
