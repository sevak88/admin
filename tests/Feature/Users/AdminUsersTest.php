<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Admin::resources([PostResource::class]);
});

it('hides the Admin users screen while users and roles are both off', function () {
    actingAs(createAdminUser(), 'admin');

    expect(getJson(route('admin.api.resources.index'))->json('data.*.uri_key'))->not->toContain('admin-users');
    getJson(route('admin.api.records.index', 'admin-users'))->assertNotFound();
});

it('shows the Admin users screen without roles, and turns it on with roles', function (array $settings, array $expected) {
    config()->set($settings);
    $admin = createAdminUser();
    giveRole($admin, isSuper: true);
    actingAs($admin, 'admin');

    expect(getJson(route('admin.api.resources.index'))->json('data.*.uri_key'))->toBe($expected);
})->with([
    'users only' => [['admin.users.enabled' => true], ['admin-users']],
    'roles only' => [['admin.roles.enabled' => true], ['admin-roles', 'admin-users', 'posts']],
    'both' => [['admin.users.enabled' => true, 'admin.roles.enabled' => true], ['admin-roles', 'admin-users', 'posts']],
]);

describe('without roles', function () {
    beforeEach(function () {
        config()->set('admin.users.enabled', true);
    });

    it('lets every admin create, edit and delete other admins by default', function () {
        actingAs(createAdminUser(), 'admin');
        $other = createAdminUser('other@example.test');

        postJson(route('admin.api.records.store', 'admin-users'), [
            'name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'long-enough-password',
        ])->assertCreated();
        putJson(route('admin.api.records.update', ['admin-users', $other]), ['name' => 'Renamed', 'email' => 'other@example.test'])->assertOk();
        deleteJson(route('admin.api.records.destroy', ['admin-users', $other]))->assertNoContent();

        expect(AdminUser::query()->pluck('email')->all())->toEqualCanonicalizing(['admin@example.test', 'sam@example.test']);
    });

    it('has no roles field', function () {
        actingAs(createAdminUser(), 'admin');

        $fields = getJson(route('admin.api.resources.show', 'admin-users'))->assertOk()->json('data.fields.*.attribute');

        expect($fields)->toBe(['name', 'email', 'password']);
    });

    it('follows the manageAdminUsers gate a host defines', function (string $email, int $status) {
        Gate::define('manageAdminUsers', fn (AdminUser $user): bool => $user->email === 'owner@example.test');
        actingAs(createAdminUser($email), 'admin');

        getJson(route('admin.api.records.index', 'admin-users'))->assertStatus($status);
    })->with([
        'refused' => ['admin@example.test', 403],
        'allowed' => ['owner@example.test', 200],
    ]);

    it('refuses duplicate emails and short passwords', function () {
        actingAs(createAdminUser(), 'admin');

        postJson(route('admin.api.records.store', 'admin-users'), ['name' => 'Sam', 'email' => 'admin@example.test', 'password' => 'short'])
            ->assertJsonValidationErrors(['email', 'password']);
    });

    it('leaves deleting your own account to the account page', function () {
        $admin = createAdminUser();
        createAdminUser('other@example.test');
        actingAs($admin, 'admin');

        deleteJson(route('admin.api.records.destroy', ['admin-users', $admin]))->assertForbidden();
    });
});
