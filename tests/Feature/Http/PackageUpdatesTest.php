<?php

use Illuminate\Support\Facades\Http;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Support\PackageUpdates;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    Http::preventStrayRequests();
    Admin::resources([PostResource::class]);
    actingAs(createAdminUser(), 'admin');
});

/**
 * @param  list<string>  $laravel
 */
function fakePackagist(array $laravel): void
{
    $releases = fn (array $versions): array => array_map(fn (string $version): array => ['version' => $version], $versions);

    Http::fake([
        'repo.packagist.org/p2/laravel/framework.json' => Http::response(['packages' => ['laravel/framework' => $releases($laravel)]]),
        'repo.packagist.org/p2/webtop-us/admin.json' => Http::response(['packages' => ['webtop-us/admin' => $releases(['v0.10.0', 'v0.9.0'])]]),
    ]);
}

/**
 * @return list<array{status: string, version: ?string}>
 */
function laravelUpdates(): array
{
    return collect(getJson(route('admin.api.system-info.updates'))->assertOk()->json('data'))
        ->where('key', 'laravel')
        ->map(fn (array $update): array => ['status' => $update['status'], 'version' => $update['version']])
        ->values()
        ->all();
}

it('tells updates of the installed major version and new major versions apart', function () {
    $major = (int) app()->version();
    fakePackagist([($major + 1).'.0.0-beta.1', 'v'.($major + 1).'.2.0', "v{$major}.999.0", "v{$major}.1000.0", 'v1.0.0']);

    expect(laravelUpdates())->toBe([
        ['status' => 'update', 'version' => "{$major}.1000.0"],
        ['status' => 'major', 'version' => ($major + 1).'.2.0'],
    ]);
});

it('says when the installed version is the newest, and ignores prereleases', function () {
    fakePackagist(['v'.((int) app()->version() + 1).'.0.0-RC1', 'v'.app()->version()]);

    expect(laravelUpdates())->toBe([['status' => 'current', 'version' => null]]);
});

it('gives the latest release for a development version', function () {
    fakePackagist(['v'.app()->version()]);

    $compare = new ReflectionMethod(PackageUpdates::class, 'compare');

    expect($compare->invoke(null, 'dev-main', [0 => '0.10.0']))->toBe([['status' => 'latest', 'version' => '0.10.0']]);
});

it('links a newer release of the package to its changes in the changelog, and Laravel\'s to nothing', function () {
    fakePackagist(['v'.((int) app()->version() + 1).'.0.0']);

    $updates = collect(getJson(route('admin.api.system-info.updates'))->assertOk()->json('data'))->keyBy('key');

    expect($updates['admin']['version'])->toBe('0.10.0')
        ->and($updates['admin']['notes_url'])->toBe('https://admin.webtop.us/docs/reference/changelog.html#0-10-0')
        ->and($updates['laravel']['notes_url'])->toBeNull();
});

it('answers unknown when Packagist fails, and caches every answer', function (mixed $response) {
    Http::fake(['repo.packagist.org/*' => $response]);

    expect(laravelUpdates())->toBe([['status' => 'unknown', 'version' => null]]);
    laravelUpdates();

    Http::assertSentCount(count(PackageUpdates::PACKAGES));
})->with([
    'a server error' => [fn () => Http::response('down', 500)],
    'an answer of another shape' => [fn () => Http::response(['packages' => 'none'])],
]);

it('answers unknown when Packagist cannot be reached', function () {
    Http::fake(['repo.packagist.org/*' => Http::failedConnection()]);

    expect(laravelUpdates())->toBe([['status' => 'unknown', 'version' => null]]);
});

it('never asks Packagist for the menu itself, or while the check is off', function () {
    Http::fake();
    getJson(route('admin.api.system-info'))->assertOk()->assertJsonPath('checks_updates', true);

    config()->set('admin.system_info.check_updates', false);
    getJson(route('admin.api.system-info'))->assertOk()->assertJsonPath('checks_updates', false);
    getJson(route('admin.api.system-info.updates'))->assertNotFound();

    Http::assertNothingSent();
});

it('refuses admins without a super role while roles are on', function () {
    Http::fake();
    config()->set('admin.roles.enabled', true);

    getJson(route('admin.api.system-info.updates'))->assertForbidden();
    Http::assertNothingSent();
});
