<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use WebtopUs\Admin\Backups\BackupContents;
use WebtopUs\Admin\Backups\Backups;
use WebtopUs\Admin\Backups\RunBackup;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    config()->set('admin.backups', ['enabled' => true, 'connection' => null, 'queue' => null]);
    config()->set('backup.backup.name', 'shop');
    config()->set('backup.backup.destination.disks', ['backups']);
    Storage::fake('backups');
    Cache::flush();
    Admin::resources([PostResource::class]);
});

it('lists the backups on every disk, newest first, and leaves out other files', function () {
    config()->set('backup.backup.destination.disks', ['backups', 'offsite']);
    Storage::fake('offsite');
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'older');
    Storage::disk('offsite')->put('shop/2026-12-15-02-00-00.zip', 'newest');
    Storage::disk('backups')->put('shop/notes.txt', 'not a backup');
    Storage::disk('backups')->put('other-app/2026-12-16-02-00-00.zip', 'another app');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.backups.index'))
        ->assertOk()
        ->assertJsonPath('data.*.name', ['2026-12-15-02-00-00.zip', '2026-12-01-02-00-00.zip'])
        ->assertJsonPath('data.*.disk', ['offsite', 'backups'])
        ->assertJsonPath('data.0.size', 6)
        ->assertJsonPath('data.0.date', '2026-12-15T02:00:00+00:00')
        ->assertJsonPath('disks', [['name' => 'backups', 'reachable' => true], ['name' => 'offsite', 'reachable' => true]])
        ->assertJsonPath('running', null)
        ->assertJsonPath('failure', null)
        ->assertJsonPath('abilities', ['create' => true, 'delete' => true]);
});

it('marks a disk that cannot be read and still lists the others', function () {
    config()->set('backup.backup.destination.disks', ['backups', 'missing']);
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.backups.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('disks.1', ['name' => 'missing', 'reachable' => false]);
});

it('downloads a backup found by its disk and name', function () {
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip contents');
    actingAs(createAdminUser(), 'admin');

    $response = get(route('admin.api.backups.download', ['backups', '2026-12-01-02-00-00.zip']))
        ->assertOk()
        ->assertDownload('2026-12-01-02-00-00.zip')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->streamedContent())->toBe('zip contents');
});

it('answers 404 for a name or disk the listing does not hold', function (string $disk, string $name) {
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    Storage::disk('backups')->put('secret.zip', 'outside the backup folder');
    Storage::fake('local');
    Storage::disk('local')->put('shop/2026-12-01-02-00-00.zip', 'on a disk spatie does not use');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.backups.download', [$disk, $name]))->assertNotFound();
    deleteJson(route('admin.api.backups.destroy', [$disk, $name]))->assertNotFound();
})->with([
    'unknown name' => ['backups', '2026-12-02-02-00-00.zip'],
    'outside the folder' => ['backups', 'secret.zip'],
    'traversal' => ['backups', '..%2Fsecret.zip'],
    'disk not in the config' => ['local', '2026-12-01-02-00-00.zip'],
]);

it('deletes a backup', function () {
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    actingAs(createAdminUser(), 'admin');

    deleteJson(route('admin.api.backups.destroy', ['backups', '2026-12-01-02-00-00.zip']))->assertNoContent();

    Storage::disk('backups')->assertMissing('shop/2026-12-01-02-00-00.zip');
});

it('starts a backup on the configured queue, and refuses a second one while it runs', function () {
    Queue::fake();
    config()->set('admin.backups.queue', 'backups');
    $admin = createAdminUser();
    $admin->update(['name' => 'Ada']);
    actingAs($admin, 'admin');

    postJson(route('admin.api.backups.store'), ['contents' => 'database'])
        ->assertStatus(202)
        ->assertJsonPath('running.contents', 'database')
        ->assertJsonPath('running.started_by', 'Ada');

    Queue::assertPushedOn('backups', RunBackup::class, fn (RunBackup $job): bool => $job->contents === BackupContents::Database);

    postJson(route('admin.api.backups.store'), ['contents' => 'full'])
        ->assertStatus(409)
        ->assertJsonPath('message', __('admin::ui.backups_already_running'));

    getJson(route('admin.api.backups.index'))->assertJsonPath('running.contents', 'database');
    Queue::assertPushed(RunBackup::class, 1);
});

it('refuses contents it does not know', function () {
    Queue::fake();
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.backups.store'), ['contents' => 'everything'])->assertUnprocessable()->assertJsonValidationErrors('contents');
    postJson(route('admin.api.backups.store'))->assertUnprocessable();

    Queue::assertNothingPushed();
});

it('runs spatie\'s backup and clears the running mark', function () {
    $source = sys_get_temp_dir().'/admin-backup-source-'.uniqid();
    File::ensureDirectoryExists($source);
    file_put_contents($source.'/invoice.txt', 'paid');
    config()->set('backup.backup.source.files.include', [$source]);
    config()->set('backup.backup.source.databases', []);
    Notification::fake();
    actingAs(createAdminUser(), 'admin');
    // spatie's commands are made with its config when Artisan starts, so start Artisan again with the config above.
    app()->forgetScopedInstances();
    app(Kernel::class)->setArtisan(null);

    try {
        // The sync queue runs the job before the response, so the backup is listed at once.
        postJson(route('admin.api.backups.store'), ['contents' => 'files'])->assertStatus(202)->assertJsonPath('running', null);
    } finally {
        File::deleteDirectory($source);
    }

    expect(Storage::disk('backups')->files('shop'))->toHaveCount(1)
        ->and(Backups::running())->toBeNull()
        ->and(Backups::lastFailure())->toBeNull();

    getJson(route('admin.api.backups.index'))->assertJsonCount(1, 'data');
});

it('remembers a failed backup until the next one starts', function () {
    config()->set('backup.backup.destination.disks', ['missing']);
    config()->set('backup.backup.source.databases', []);
    Notification::fake();
    app()->forgetScopedInstances();
    app(Kernel::class)->setArtisan(null);

    (new RunBackup(BackupContents::Files))->handle();

    expect(Backups::running())->toBeNull()
        ->and(Backups::lastFailure())->toMatchArray(['contents' => 'files']);

    Queue::fake();
    Backups::start(BackupContents::Full, 'Ada');

    expect(Backups::lastFailure())->toBeNull();
});

it('answers 404 for every route while the screen is off, and hides it from the app', function () {
    config()->set('admin.backups.enabled', false);
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.backups.index'))->assertNotFound();
    postJson(route('admin.api.backups.store'), ['contents' => 'full'])->assertNotFound();
    getJson(route('admin.api.backups.download', ['backups', '2026-12-01-02-00-00.zip']))->assertNotFound();
    deleteJson(route('admin.api.backups.destroy', ['backups', '2026-12-01-02-00-00.zip']))->assertNotFound();
    get(route('admin.app'))->assertOk()->assertViewHas('config.backups', null);
});

it('tells the app what the admin may do', function () {
    Gate::define(Backups::DELETE_GATE, fn (): bool => false);
    actingAs(createAdminUser(), 'admin');

    get(route('admin.app'))->assertOk()->assertViewHas('config.backups', ['create' => true, 'delete' => false]);
});

it('refuses guests', function () {
    getJson(route('admin.api.backups.index'))->assertUnauthorized();
});

it('follows the host\'s gates', function () {
    Queue::fake();
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    Gate::define(Backups::CREATE_GATE, fn (): bool => false);
    Gate::define(Backups::DELETE_GATE, fn (): bool => false);
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.backups.index'))->assertOk()->assertJsonPath('abilities', ['create' => false, 'delete' => false]);
    postJson(route('admin.api.backups.store'), ['contents' => 'full'])->assertForbidden();
    deleteJson(route('admin.api.backups.destroy', ['backups', '2026-12-01-02-00-00.zip']))->assertForbidden();
    Queue::assertNothingPushed();
    Storage::disk('backups')->assertExists('shop/2026-12-01-02-00-00.zip');

    Gate::define(Backups::VIEW_GATE, fn (): bool => false);

    getJson(route('admin.api.backups.index'))->assertForbidden();
    getJson(route('admin.api.backups.download', ['backups', '2026-12-01-02-00-00.zip']))->assertForbidden();
    get(route('admin.app'))->assertOk()->assertViewHas('config.backups', null);
});

it('needs each backup permission while roles are on', function () {
    Queue::fake();
    config()->set('admin.roles.enabled', true);
    Storage::disk('backups')->put('shop/2026-12-01-02-00-00.zip', 'zip');
    $admin = createAdminUser();
    $role = giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');

    getJson(route('admin.api.backups.index'))->assertForbidden();

    $role->update(['permissions' => [Roles::VIEW_BACKUPS]]);
    $admin->unsetRelation('adminRoles');

    getJson(route('admin.api.backups.index'))->assertOk()->assertJsonPath('abilities', ['create' => false, 'delete' => false]);
    postJson(route('admin.api.backups.store'), ['contents' => 'full'])->assertForbidden();
    deleteJson(route('admin.api.backups.destroy', ['backups', '2026-12-01-02-00-00.zip']))->assertForbidden();

    $role->update(['permissions' => [Roles::VIEW_BACKUPS, Roles::CREATE_BACKUPS, Roles::DELETE_BACKUPS]]);
    $admin->unsetRelation('adminRoles');

    postJson(route('admin.api.backups.store'), ['contents' => 'full'])->assertStatus(202);
    deleteJson(route('admin.api.backups.destroy', ['backups', '2026-12-01-02-00-00.zip']))->assertNoContent();
});

it('offers the backup permissions on the Roles screen only while the screen is on', function () {
    config()->set('admin.roles.enabled', true);

    expect(Roles::permissionNames())->toContain(Roles::VIEW_BACKUPS, Roles::CREATE_BACKUPS, Roles::DELETE_BACKUPS);

    config()->set('admin.backups.enabled', false);

    expect(Roles::permissionNames())->not->toContain(Roles::VIEW_BACKUPS)
        ->and(fn () => Admin::permission(Roles::CREATE_BACKUPS, 'Mine'))->toThrow(InvalidArgumentException::class);
});
