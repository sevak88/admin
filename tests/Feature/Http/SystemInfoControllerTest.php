<?php

use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Support\SystemInfo;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    config()->set('admin.roles.enabled', true);
    Admin::resources([PostResource::class]);

    $this->superAdmin = createAdminUser('super@example.test');
    giveRole($this->superAdmin, isSuper: true);
});

/**
 * @return array<string, array{key: string, label: string, value: ?string, warning: ?string}>
 */
function systemInfoItems(): array
{
    return collect(getJson(route('admin.api.system-info'))->assertOk()->json('data'))
        ->flatMap(fn (array $group): array => $group['items'])
        ->keyBy('key')
        ->all();
}

it('shows super admins the system information', function () {
    actingAs($this->superAdmin, 'admin');

    getJson(route('admin.api.system-info'))
        ->assertOk()
        ->assertJsonPath('data.*.key', ['application', 'versions', 'services', 'server']);

    $items = systemInfoItems();

    expect($items['php']['value'])->toBe(PHP_VERSION)
        ->and($items['laravel']['value'])->toBe(app()->version())
        ->and($items['environment']['value'])->toBe('testing')
        ->and($items['database']['value'])->toStartWith('SQLite ')
        ->and(collect($items)->pluck('label')->filter(fn (string $label): bool => str_contains($label, 'admin::'))->all())->toBe([]);
});

it('refuses guests', function () {
    getJson(route('admin.api.system-info'))->assertUnauthorized();
});

it('refuses admins without a super role while roles are on', function () {
    $editor = createAdminUser('editor@example.test');
    giveRole($editor, ['posts.view', 'admin-users.view', 'admin-roles.view']);
    actingAs($editor, 'admin');

    getJson(route('admin.api.system-info'))->assertForbidden();
});

it('returns 404 while it is off, and the page has no button', function () {
    config()->set('admin.system_info.enabled', false);
    actingAs($this->superAdmin, 'admin');

    getJson(route('admin.api.system-info'))->assertNotFound();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['systemInfo'])->toBeFalse();
});

it('is open to every admin while roles are off', function () {
    config()->set('admin.roles.enabled', false);
    actingAs(createAdminUser('editor@example.test'), 'admin');

    getJson(route('admin.api.system-info'))->assertOk();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['systemInfo'])->toBeTrue();
});

it('gives the page the button for super admins', function () {
    actingAs($this->superAdmin, 'admin');

    expect(get(route('admin.app'))->assertOk()->viewData('config')['systemInfo'])->toBeTrue();
});

it('leaves the button out for other admins while roles are on', function () {
    $editor = createAdminUser('editor@example.test');
    giveRole($editor, ['posts.view']);
    actingAs($editor, 'admin');

    expect(get(route('admin.app'))->assertOk()->viewData('config')['systemInfo'])->toBeFalse();
});

it('warns about debug mode in production only', function (string $environment, bool $debugs, bool $warns) {
    app()->detectEnvironment(fn (): string => $environment);
    config()->set('app.debug', $debugs);

    $items = collect(SystemInfo::describe())->flatMap(fn (array $group): array => $group['items'])->keyBy('key');

    expect($items['debug']['warning'] !== null)->toBe($warns);
})->with([
    'production with debug' => ['production', true, true],
    'production without debug' => ['production', false, false],
    'local with debug' => ['local', true, false],
]);

it('shows only the driver when the database does not answer', function () {
    DB::shouldReceive('connection')->andThrow(new RuntimeException('SQLSTATE[HY000] secret-host'));
    config()->set('database.connections.'.config('database.default').'.driver', 'mysql');

    $items = collect(SystemInfo::describe())->flatMap(fn (array $group): array => $group['items'])->keyBy('key');

    expect($items['database']['value'])->toBe('mysql');
});
