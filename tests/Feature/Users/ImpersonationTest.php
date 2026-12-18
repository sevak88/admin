<?php

use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Users\Impersonation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    config()->set(['admin.roles.enabled' => true, 'admin.impersonation.enabled' => true]);
    Admin::resources([PostResource::class]);

    $this->superAdmin = createAdminUser('super@example.test');
    $this->superAdmin->update(['name' => 'Super']);
    giveRole($this->superAdmin, isSuper: true);

    $this->editor = createAdminUser('editor@example.test');
    $this->editor->update(['name' => 'Editor']);
    giveRole($this->editor, ['admin-users.view', 'admin-users.update']);
});

/**
 * @return list<string>
 */
function actionKeysOf(string $route, AdminUser $record): array
{
    return collect(getJson(route($route, ['admin-users', $record]))->assertOk()->json('data.actions'))->pluck('key')->all();
}

function impersonate(AdminUser $target): TestResponse
{
    return postJson(route('admin.api.records.actions.run', ['admin-users', $target, 'impersonate']));
}

it('offers Log in as to super admins on the list and the admin page, but not for themselves', function () {
    actingAs($this->superAdmin, 'admin');

    $rows = collect(getJson(route('admin.api.records.index', 'admin-users'))->assertOk()->json('data'))
        ->mapWithKeys(fn (array $row): array => [$row['id'] => collect($row['actions'])->pluck('key')->all()]);

    expect($rows[$this->editor->id])->toBe(['impersonate'])
        ->and($rows[$this->superAdmin->id])->toBe([])
        ->and(actionKeysOf('admin.api.records.show', $this->editor))->toBe(['impersonate']);
});

it('refuses admins without a super role, even with every Admin users permission', function () {
    $manager = createAdminUser('manager@example.test');
    giveRole($manager, ['admin-users.view', 'admin-users.create', 'admin-users.update', 'admin-users.delete']);
    actingAs($manager, 'admin');

    expect(actionKeysOf('admin.api.records.show', $this->editor))->toBe([]);
    impersonate($this->editor)->assertNotFound();
    assertAuthenticatedAs($manager, 'admin');
});

it('is not offered while it or roles are off', function (array $settings) {
    config()->set($settings);
    actingAs($this->superAdmin, 'admin');

    expect(actionKeysOf('admin.api.records.show', $this->editor))->toBe([]);
    impersonate($this->editor)->assertNotFound();
    assertAuthenticatedAs($this->superAdmin, 'admin');
})->with([
    'off' => [['admin.impersonation.enabled' => false]],
    'roles off' => [['admin.roles.enabled' => false, 'admin.users.enabled' => true]],
]);

it('still returns to the super admin after it is turned off', function () {
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    config()->set('admin.impersonation.enabled', false);

    deleteJson(route('admin.api.impersonation.destroy'))->assertOk()->assertJsonPath('data.redirect', route('admin.app'));
    assertAuthenticatedAs($this->superAdmin, 'admin');
});

it('refuses logging in as yourself', function () {
    actingAs($this->superAdmin, 'admin');

    impersonate($this->superAdmin)->assertForbidden();
});

it('refuses admins with an unverified email while verification is on', function () {
    config()->set('admin.registration.email_verification', true);
    $this->editor->forceFill(['email_verified_at' => null])->save();
    actingAs($this->superAdmin, 'admin');

    impersonate($this->editor)->assertForbidden();
    assertAuthenticatedAs($this->superAdmin, 'admin');
});

it('logs in as the admin, reloads the admin, and records who did it', function () {
    actingAs($this->superAdmin, 'admin');

    impersonate($this->editor)->assertOk()->assertJsonPath('data', ['type' => 'redirect', 'message' => null, 'url' => route('admin.app')]);

    assertAuthenticatedAs($this->editor, 'admin');
    expect(Impersonation::impersonator())->toBe(['id' => $this->superAdmin->id, 'name' => 'Super']);

    $entry = AdminAuditLog::query()->latest('id')->firstOrFail();

    expect($entry->only(['resource', 'auditable_id', 'event', 'action', 'user_id', 'user_name', 'meta']))->toBe([
        'resource' => 'admin-users',
        'auditable_id' => (string) $this->editor->id,
        'event' => 'action',
        'action' => 'impersonate',
        'user_id' => (string) $this->superAdmin->id,
        'user_name' => 'Super',
        'meta' => null,
    ]);
});

it('works only with the logged in admin\'s own roles afterwards', function () {
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    getJson(route('admin.api.records.index', 'posts'))->assertForbidden();
    getJson(route('admin.api.records.index', 'admin-roles'))->assertForbidden();
});

it('does not log in as a third admin while logged in as someone else', function () {
    $otherSuper = createAdminUser('other-super@example.test');
    giveRole($otherSuper, isSuper: true);
    actingAs($this->superAdmin, 'admin');
    impersonate($otherSuper)->assertOk();

    expect(actionKeysOf('admin.api.records.show', $this->editor))->toBe([]);
    impersonate($this->editor)->assertNotFound();
    assertAuthenticatedAs($otherSuper, 'admin');
});

it('names the super admin on entries written while logged in as someone else', function () {
    $third = createAdminUser('third@example.test');
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    putJson(route('admin.api.records.update', ['admin-users', $third]), ['name' => 'Renamed', 'email' => 'third@example.test'])->assertOk();

    $entry = AdminAuditLog::query()->latest('id')->firstOrFail();

    expect($entry->user_name)->toBe('Editor')
        ->and($entry->meta)->toBe(['impersonator' => ['id' => $this->superAdmin->id, 'name' => 'Super']]);
});

it('tells the page who to return to', function () {
    actingAs($this->superAdmin, 'admin');
    get(route('admin.app'))->assertViewHas('config', fn (array $config): bool => $config['impersonation'] === null);

    impersonate($this->editor)->assertOk();

    get(route('admin.app'))->assertViewHas('config.impersonation', ['impersonatorName' => 'Super', 'userEmail' => 'editor@example.test'])
        ->assertViewHas('config.userName', 'Editor');
});

it('returns to the super admin\'s own account', function () {
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    deleteJson(route('admin.api.impersonation.destroy'))->assertOk()->assertJsonPath('data.redirect', route('admin.app'));

    assertAuthenticatedAs($this->superAdmin, 'admin');
    expect(Impersonation::isActive())->toBeFalse();
});

it('answers 404 when nobody logged in as someone else', function () {
    actingAs($this->superAdmin, 'admin');

    deleteJson(route('admin.api.impersonation.destroy'))->assertNotFound();
    assertAuthenticatedAs($this->superAdmin, 'admin');
});

it('logs out instead of returning when the super admin changed their password or was deleted', function (Closure $change) {
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    $change($this->superAdmin);

    deleteJson(route('admin.api.impersonation.destroy'))->assertOk()->assertJsonPath('data.redirect', route('admin.login'));

    assertGuest('admin');
})->with([
    'password changed' => [fn (AdminUser $user) => $user->update(['password' => 'a-new-password'])],
    'deleted' => [fn (AdminUser $user) => $user->delete()],
]);

it('ends it on log out', function () {
    actingAs($this->superAdmin, 'admin');
    impersonate($this->editor)->assertOk();

    post(route('admin.logout'))->assertRedirect(route('admin.login'));

    assertGuest('admin');
    expect(Impersonation::isActive())->toBeFalse();
});
