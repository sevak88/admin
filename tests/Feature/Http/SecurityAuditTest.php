<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Support\SecurityAudit;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    Http::preventStrayRequests();
    Admin::resources([PostResource::class]);
    actingAs(createAdminUser(), 'admin');

    $this->installedPath = tempnam(sys_get_temp_dir(), 'admin-installed-');
});

afterEach(function () {
    @unlink($this->installedPath);
});

/**
 * @param  array<string, string>  $versions
 * @param  list<string>  $dev
 */
function writeInstalled(string $path, array $versions, array $dev = [], string $privateName = 'acme/secret'): void
{
    $packages = [];

    foreach ($versions as $name => $version) {
        $packages[] = ['name' => $name, 'version' => "v{$version}", 'version_normalized' => "{$version}.0", 'notification-url' => 'https://packagist.org/downloads/'];
    }

    $packages[] = ['name' => $privateName, 'version' => '1.0.0', 'version_normalized' => '1.0.0.0'];

    file_put_contents($path, json_encode(['packages' => $packages, 'dev-package-names' => $dev]));
}

/**
 * @param  array<string, list<array<string, mixed>>>  $advisories
 */
function fakeAdvisories(array $advisories): void
{
    Http::fake(['packagist.org/api/security-advisories/*' => Http::response(['advisories' => $advisories])]);
}

it('reports the advisories that affect an installed version, the most severe first', function () {
    writeInstalled($this->installedPath, ['acme/web' => '2.1.0', 'acme/tool' => '1.0.0', 'acme/fine' => '3.0.0'], ['acme/tool']);
    fakeAdvisories([
        'acme/web' => [
            ['title' => 'Low one', 'affectedVersions' => '>=2.0.0,<2.2.0', 'severity' => 'low', 'cve' => null, 'link' => 'javascript:alert(1)'],
            ['title' => 'High one', 'affectedVersions' => '<1.5.0|>=2.0.0,<2.1.1', 'severity' => 'high', 'cve' => 'CVE-2026-1', 'link' => 'https://example.test/1'],
            ['title' => 'Fixed', 'affectedVersions' => '<2.1.0', 'severity' => 'critical', 'cve' => null, 'link' => null],
        ],
        'acme/tool' => [['title' => 'Critical one', 'affectedVersions' => '<=1.0.0', 'severity' => 'critical', 'cve' => null, 'link' => null]],
        'acme/fine' => [],
    ]);

    expect(SecurityAudit::report($this->installedPath))->toBe([
        'status' => 'vulnerable',
        'checked' => 3,
        'skipped' => 1,
        'advisories' => 3,
        'packages' => [
            ['name' => 'acme/tool', 'version' => '1.0.0', 'dev' => true, 'advisories' => [
                ['title' => 'Critical one', 'severity' => 'critical', 'cve' => null, 'link' => null],
            ]],
            ['name' => 'acme/web', 'version' => '2.1.0', 'dev' => false, 'advisories' => [
                ['title' => 'High one', 'severity' => 'high', 'cve' => 'CVE-2026-1', 'link' => 'https://example.test/1'],
                ['title' => 'Low one', 'severity' => 'low', 'cve' => null, 'link' => null],
            ]],
        ],
    ]);
});

it('never sends the name of a package from elsewhere than Packagist', function () {
    writeInstalled($this->installedPath, ['acme/web' => '2.1.0']);
    fakeAdvisories([]);

    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('safe');
    Http::assertSent(fn (Request $request): bool => $request['packages'] === ['acme/web'] && ! str_contains($request->body(), 'secret'));
});

it('counts a range it cannot read as affected', function () {
    writeInstalled($this->installedPath, ['acme/web' => '2.1.0']);
    fakeAdvisories(['acme/web' => [['title' => 'Odd', 'affectedVersions' => 'not a range !!', 'severity' => null]]]);

    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('vulnerable');
});

it('asks again as soon as a package is updated, and not before', function () {
    fakeAdvisories(['acme/web' => [['title' => 'One', 'affectedVersions' => '<2.2.0', 'severity' => 'low']]]);

    writeInstalled($this->installedPath, ['acme/web' => '2.1.0']);
    SecurityAudit::report($this->installedPath);
    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('vulnerable');
    Http::assertSentCount(1);

    writeInstalled($this->installedPath, ['acme/web' => '2.2.0']);
    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('safe');
    Http::assertSentCount(2);
});

it('is unknown, never safe, when it cannot check', function (mixed $response) {
    writeInstalled($this->installedPath, ['acme/web' => '2.1.0']);
    Http::fake(['packagist.org/*' => $response]);

    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('unknown');
})->with([
    'a server error' => [fn () => Http::response('down', 500)],
    'no connection' => [fn () => Http::failedConnection()],
    'an answer of another shape' => [fn () => Http::response(['error' => 'no'])],
]);

it('is unknown when Composer\'s file is missing or broken', function (string $contents) {
    file_put_contents($this->installedPath, $contents);

    expect(SecurityAudit::report($this->installedPath)['status'])->toBe('unknown')
        ->and(SecurityAudit::report('/missing/installed.json')['status'])->toBe('unknown');
})->with(['', '{"packages": []}', 'not json']);

it('answers the report of the running app', function () {
    fakeAdvisories([]);

    getJson(route('admin.api.system-info'))->assertOk()->assertJsonPath('checks_security', true);
    $report = getJson(route('admin.api.system-info.security'))->assertOk()->assertJsonPath('data.status', 'safe');

    expect($report->json('data.checked'))->toBeGreaterThan(10);
});

it('returns 404 while the system information button is off', function () {
    Http::fake();
    config()->set('admin.system_info.enabled', false);

    getJson(route('admin.api.system-info.security'))->assertNotFound();
    Http::assertNothingSent();
});

it('refuses admins without a super role while roles are on', function () {
    Http::fake();
    config()->set('admin.roles.enabled', true);

    getJson(route('admin.api.system-info.security'))->assertForbidden();
    Http::assertNothingSent();
});

it('is open to super admins while roles are on', function () {
    fakeAdvisories([]);
    config()->set('admin.roles.enabled', true);
    giveRole(auth('admin')->user(), isSuper: true);

    getJson(route('admin.api.system-info.security'))->assertOk();
});
