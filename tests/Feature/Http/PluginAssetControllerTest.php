<?php

use Illuminate\Support\Facades\File;
use Sevak88\Admin\Facades\Admin;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();

    $this->pluginDirectory = sys_get_temp_dir().'/admin-plugin-'.uniqid();
    File::ensureDirectoryExists($this->pluginDirectory);
    File::put("{$this->pluginDirectory}/field.js", 'window.loaded = true;');
    File::put("{$this->pluginDirectory}/field.css", '.field { color: red; }');
    File::ensureDirectoryExists(public_path('vendor/admin'));
    File::put(public_path('vendor/admin/admin.js'), 'admin');

    Admin::script('field', "{$this->pluginDirectory}/field.js");
    Admin::style('field', "{$this->pluginDirectory}/field.css");
});

afterEach(function () {
    File::deleteDirectory($this->pluginDirectory);
    File::deleteDirectory(public_path('vendor/admin'));
});

it('adds plugin assets to the page after the admin script', function () {
    actingAs(User::named('viewer'), 'admin');

    $version = md5_file("{$this->pluginDirectory}/field.js");
    $content = get(route('admin.app'))->assertOk()->getContent();

    expect(strpos($content, "plugins/scripts/field?v={$version}"))
        ->toBeGreaterThan(strpos($content, 'vendor/admin/admin.js'))
        ->and($content)->toContain('plugins/styles/field?v=');
});

it('keeps URLs as they are', function () {
    Admin::script('remote', 'https://cdn.example.test/field.js');
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertSee('src="https://cdn.example.test/field.js"', false);
});

it('escapes plugin URLs in the page', function () {
    Admin::script('remote', 'https://example.test/"><script>alert(1)</script>');
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertDontSee('"><script>alert(1)', false);
});

it('serves a script with its content type', function () {
    actingAs(User::named('viewer'), 'admin');

    $response = get(route('admin.plugins.asset', ['scripts', 'field']))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/javascript')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable')
        ->and($response->baseResponse->getFile()->getContent())->toBe('window.loaded = true;');
});

it('serves a stylesheet with its content type', function () {
    actingAs(User::named('viewer'), 'admin');

    $response = get(route('admin.plugins.asset', ['styles', 'field']))->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/css');
});

it('returns 404 for a name that was not registered', function () {
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.plugins.asset', ['scripts', 'unknown']))->assertNotFound();
});

it('returns 404 for an asset registered as a URL', function () {
    Admin::script('remote', 'https://cdn.example.test/field.js');
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.plugins.asset', ['scripts', 'remote']))->assertNotFound();
});

it('never serves a file from a path in the request', function (string $path) {
    actingAs(User::named('viewer'), 'admin');

    $response = get("/admin-app/plugins/scripts/{$path}");

    expect($response->getContent())->not->toContain('APP_KEY');
    $response->assertDontSee('<?php', false);
})->with([
    'traversal' => ['..%2F..%2F.env'],
    'encoded traversal' => ['%2e%2e%2f%2e%2e%2fcomposer.json'],
]);

it('refuses other asset types', function () {
    actingAs(User::named('viewer'), 'admin');

    expect(get('/admin-app/plugins/config/field')->getContent())->not->toContain('window.loaded');
});

it('requires a login', function () {
    getJson(route('admin.plugins.asset', ['scripts', 'field']))->assertUnauthorized();
});
