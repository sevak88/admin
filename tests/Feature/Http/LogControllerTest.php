<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Logs\LogFiles;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    $this->logDirectory = sys_get_temp_dir().'/admin-logs-'.uniqid();
    File::ensureDirectoryExists($this->logDirectory);

    config()->set('admin.logs', ['enabled' => true, 'directory' => $this->logDirectory, 'per_page' => 50]);
    Admin::resources([PostResource::class]);
});

afterEach(function () {
    File::deleteDirectory($this->logDirectory);
});

function writeLog(string $directory, string $name, string $contents, ?int $modifiedAt = null): string
{
    $path = $directory.'/'.$name;
    file_put_contents($path, $contents);

    if ($modifiedAt !== null) {
        touch($path, $modifiedAt);
    }

    return $path;
}

it('lists the log files, most recently changed first, and leaves out other files', function () {
    writeLog($this->logDirectory, 'laravel-2026-11-21.log', 'old', 1_700_000_000);
    writeLog($this->logDirectory, 'laravel-2026-11-22.log', 'new', 1_800_000_000);
    writeLog($this->logDirectory, 'notes.txt', 'not a log');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.logs.index'))
        ->assertOk()
        ->assertJsonPath('data.*.name', ['laravel-2026-11-22.log', 'laravel-2026-11-21.log'])
        ->assertJsonPath('data.0.size', 3)
        ->assertJsonPath('abilities.delete', true);
});

it('reads entries newest first, with stack traces kept with their entry', function () {
    writeLog($this->logDirectory, 'laravel.log', implode("\n", [
        '[2026-11-22 10:00:00] local.INFO: Started',
        '[2026-11-22 10:00:01] production.ERROR: Something failed {"exception":"[object] (RuntimeException)"}',
        '[stacktrace]',
        '#0 /var/www/app/Http/Kernel.php(12): handle()',
        '#1 {main}',
        '[2026-11-22 10:00:02] local.WARNING: Slow query',
        '',
    ]));
    actingAs(createAdminUser(), 'admin');

    $response = getJson(route('admin.api.logs.show', 'laravel.log'))->assertOk()->assertJsonPath('next', null);

    expect($response->json('data.*.level'))->toBe(['warning', 'error', 'info'])
        ->and($response->json('data.1'))->toMatchArray([
            'date' => '2026-11-22 10:00:01',
            'environment' => 'production',
            'message' => 'Something failed {"exception":"[object] (RuntimeException)"}',
            'details' => "[stacktrace]\n#0 /var/www/app/Http/Kernel.php(12): handle()\n#1 {main}",
            'truncated' => false,
        ])
        ->and($response->json('data.0.details'))->toBeNull();
});

it('pages through older entries from the offset the previous page gave', function () {
    $lines = array_map(fn (int $number): string => sprintf('[2026-11-22 10:00:%02d] local.INFO: Entry %d', $number, $number), range(1, 5));
    writeLog($this->logDirectory, 'laravel.log', implode("\n", $lines)."\n");
    config()->set('admin.logs.per_page', 2);
    actingAs(createAdminUser(), 'admin');

    $first = getJson(route('admin.api.logs.show', 'laravel.log'))->assertOk();
    $second = getJson(route('admin.api.logs.show', ['logFile' => 'laravel.log', 'before' => $first->json('next')]))->assertOk();
    $third = getJson(route('admin.api.logs.show', ['logFile' => 'laravel.log', 'before' => $second->json('next')]))->assertOk();

    expect($first->json('data.*.message'))->toBe(['Entry 5', 'Entry 4'])
        ->and($second->json('data.*.message'))->toBe(['Entry 3', 'Entry 2'])
        ->and($third->json('data.*.message'))->toBe(['Entry 1'])
        ->and($third->json('next'))->toBeNull();
});

it('finds every entry when the file is read in more than one chunk', function () {
    $lines = array_map(fn (int $number): string => "[2026-11-22 10:00:00] local.INFO: Entry {$number} ".str_repeat('x', 2000), range(1, 120));
    writeLog($this->logDirectory, 'laravel.log', implode("\n", $lines)."\n");
    config()->set('admin.logs.per_page', 100);
    actingAs(createAdminUser(), 'admin');

    $first = getJson(route('admin.api.logs.show', 'laravel.log'))->assertOk();
    $second = getJson(route('admin.api.logs.show', ['logFile' => 'laravel.log', 'before' => $first->json('next')]))->assertOk();

    $numbers = array_map(fn (string $message): int => (int) explode(' ', $message)[1], [...$first->json('data.*.message'), ...$second->json('data.*.message')]);

    expect($numbers)->toBe(range(120, 1))
        ->and($second->json('next'))->toBeNull();
});

it('shows text outside the entry format as entries with no level', function () {
    writeLog($this->logDirectory, 'worker.log', "Plain line one\nPlain line two\n");
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.logs.show', 'worker.log'))
        ->assertOk()
        ->assertJsonPath('data.0.level', null)
        ->assertJsonPath('data.0.message', 'Plain line one')
        ->assertJsonPath('data.0.details', 'Plain line two');
});

it('shortens very long entries and says so', function () {
    writeLog($this->logDirectory, 'laravel.log', '[2026-11-22 10:00:00] local.ERROR: '.str_repeat('a', 5000)."\n".str_repeat("#0 frame\n", 10000));
    actingAs(createAdminUser(), 'admin');

    $entry = getJson(route('admin.api.logs.show', 'laravel.log'))->assertOk()->json('data.0');

    expect(strlen($entry['message']))->toBe(2000)
        ->and(strlen($entry['details']))->toBe(30000)
        ->and($entry['truncated'])->toBeTrue();
});

it('downloads a log file', function () {
    writeLog($this->logDirectory, 'laravel.log', "[2026-11-22 10:00:00] local.INFO: Hello\n");
    actingAs(createAdminUser(), 'admin');

    $response = get(route('admin.api.logs.download', 'laravel.log'))->assertOk()->assertDownload('laravel.log');

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('deletes a log file', function () {
    $path = writeLog($this->logDirectory, 'laravel.log', 'entry');
    actingAs(createAdminUser(), 'admin');

    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertNoContent();

    expect(file_exists($path))->toBeFalse();
});

it('only reaches files the folder lists', function (string $name) {
    writeLog($this->logDirectory, 'notes.txt', 'secret');
    file_put_contents(dirname($this->logDirectory).'/outside.log', 'secret');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.logs.show', $name))->assertNotFound();
    get(route('admin.api.logs.download', $name))->assertNotFound();
    deleteJson(route('admin.api.logs.destroy', $name))->assertNotFound();

    expect(file_exists($this->logDirectory.'/notes.txt'))->toBeTrue();
    unlink(dirname($this->logDirectory).'/outside.log');
})->with(['missing.log', 'notes.txt', '..%2Foutside.log', '.env']);

it('answers 404 everywhere while the screen is off, and leaves it out of the page config', function () {
    config()->set('admin.logs.enabled', false);
    writeLog($this->logDirectory, 'laravel.log', 'entry');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.logs.index'))->assertNotFound();
    getJson(route('admin.api.logs.show', 'laravel.log'))->assertNotFound();
    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertNotFound();
    get(route('admin.app'))->assertOk()->assertViewHas('config.logs', fn (mixed $logs): bool => $logs === null);

    expect(file_exists($this->logDirectory.'/laravel.log'))->toBeTrue();
});

it('refuses guests', function () {
    writeLog($this->logDirectory, 'laravel.log', 'entry');

    getJson(route('admin.api.logs.index'))->assertUnauthorized();
    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertUnauthorized();
});

it('follows the host gates for viewing and deleting', function () {
    $path = writeLog($this->logDirectory, 'laravel.log', 'entry');
    Gate::define(LogFiles::DELETE_GATE, fn (): bool => false);
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.logs.index'))->assertOk()->assertJsonPath('abilities.delete', false);
    get(route('admin.app'))->assertOk()->assertViewHas('config.logs', ['delete' => false]);
    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertForbidden();
    expect(file_exists($path))->toBeTrue();

    Gate::define(LogFiles::VIEW_GATE, fn (): bool => false);

    getJson(route('admin.api.logs.index'))->assertForbidden();
    getJson(route('admin.api.logs.show', 'laravel.log'))->assertForbidden();
    get(route('admin.app'))->assertOk()->assertViewHas('config.logs', fn (mixed $logs): bool => $logs === null);
});

it('needs View log files and Delete log files while roles are on', function () {
    config()->set('admin.roles.enabled', true);
    $path = writeLog($this->logDirectory, 'laravel.log', 'entry');
    $admin = createAdminUser();
    $role = giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');

    getJson(route('admin.api.logs.index'))->assertForbidden();

    $role->update(['permissions' => [Roles::VIEW_LOGS]]);
    $admin->unsetRelation('adminRoles');

    getJson(route('admin.api.logs.index'))->assertOk()->assertJsonPath('abilities.delete', false);
    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertForbidden();
    expect(file_exists($path))->toBeTrue();

    $role->update(['permissions' => [Roles::VIEW_LOGS, Roles::DELETE_LOGS]]);
    $admin->unsetRelation('adminRoles');

    deleteJson(route('admin.api.logs.destroy', 'laravel.log'))->assertNoContent();
});

it('offers the log permissions on the Roles screen only while the screen is on', function () {
    config()->set('admin.roles.enabled', true);

    expect(Roles::permissionNames())->toContain(Roles::VIEW_LOGS, Roles::DELETE_LOGS);

    config()->set('admin.logs.enabled', false);

    expect(Roles::permissionNames())->not->toContain(Roles::VIEW_LOGS)
        ->and(fn () => Admin::permission(Roles::VIEW_LOGS, 'Mine'))->toThrow(InvalidArgumentException::class);
});
