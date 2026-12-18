<?php

use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    config()->set('admin.roles.enabled', true);
    Admin::resources([PostResource::class]);
});

/**
 * An admin who manages roles and admin users, with posts.view, but is not a super admin.
 */
function roleManager(): AdminUser
{
    $manager = createAdminUser('manager@example.test');
    giveRole($manager, [
        'posts.view',
        'admin-roles.view', 'admin-roles.create', 'admin-roles.update', 'admin-roles.delete',
        'admin-users.view', 'admin-users.create', 'admin-users.update', 'admin-users.delete',
    ], name: 'Manager');

    return $manager;
}

describe('roles', function () {
    it('creates a role with permissions from the catalogue and records it in the audit log', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');

        postJson(route('admin.api.records.store', 'admin-roles'), [
            'name' => 'Editor',
            'is_super' => false,
            'permissions' => ['posts.view', 'posts.update'],
        ])->assertCreated();

        expect(AdminRole::query()->where('name', 'Editor')->sole()->permissions)->toBe(['posts.view', 'posts.update'])
            ->and(AdminAuditLog::query()->where('resource', 'admin-roles')->count())->toBe(1);
    });

    it('sends the permission grid and what the admin may give', function () {
        actingAs(roleManager(), 'admin');

        $field = collect(getJson(route('admin.api.resources.show', 'admin-roles'))->assertOk()->json('data.fields'))
            ->firstWhere('attribute', 'permissions');

        expect($field['component'])->toBe('permissions')
            ->and(collect($field['meta']['groups'])->pluck('key')->all())->toBe(['admin-roles', 'admin-users', 'posts', 'global'])
            ->and($field['meta']['grantable'])->toContain('posts.view')->not->toContain('posts.update');
    });

    it('lists the role screens first in the sidebar, after the dashboard', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');

        expect(getJson(route('admin.api.resources.index'))->assertOk()->json('data.*.uri_key'))
            ->toBe(['admin-roles', 'admin-users', 'posts']);
    });

    it('refuses permissions that are not offered', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');

        postJson(route('admin.api.records.store', 'admin-roles'), ['name' => 'Odd', 'permissions' => ['posts.fly']])
            ->assertJsonValidationErrors('permissions');
    });

    it('lets an admin give only the permissions they hold', function () {
        actingAs(roleManager(), 'admin');

        postJson(route('admin.api.records.store', 'admin-roles'), ['name' => 'Writer', 'permissions' => ['posts.update']])
            ->assertJsonValidationErrors(['permissions' => __('admin::ui.permission_not_yours')]);
        postJson(route('admin.api.records.store', 'admin-roles'), ['name' => 'Reader', 'permissions' => ['posts.view']])
            ->assertCreated();
    });

    it('drops permissions that are no longer offered when a role is read and saved', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');
        $role = AdminRole::query()->create(['name' => 'Old', 'permissions' => ['posts.view', 'pages.view']]);

        getJson(route('admin.api.records.edit', ['admin-roles', $role]))->assertJsonPath('data.fields.permissions', ['posts.view']);
        putJson(route('admin.api.records.update', ['admin-roles', $role]), ['name' => 'Old', 'is_super' => false, 'permissions' => ['posts.view']])
            ->assertOk();

        expect($role->refresh()->permissions)->toBe(['posts.view']);
    });

    it('lets only a super admin make a role super', function () {
        actingAs(roleManager(), 'admin');

        postJson(route('admin.api.records.store', 'admin-roles'), ['name' => 'Everything', 'is_super' => true])
            ->assertJsonValidationErrors(['is_super' => __('admin::ui.role_super_only')]);
    });

    it('refuses to change or delete a role that allows more than the admin', function () {
        $manager = roleManager();
        $super = AdminRole::query()->create(['name' => 'Super', 'is_super' => true]);
        $writer = AdminRole::query()->create(['name' => 'Writer', 'permissions' => ['posts.update']]);
        actingAs($manager, 'admin');

        foreach ([$super, $writer] as $role) {
            putJson(route('admin.api.records.update', ['admin-roles', $role]), ['name' => 'Taken over'])->assertForbidden();
            deleteJson(route('admin.api.records.destroy', ['admin-roles', $role]))->assertForbidden();
        }
    });

    it('keeps the last super role that someone holds', function () {
        $admin = createAdminUser();
        $role = giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');

        putJson(route('admin.api.records.update', ['admin-roles', $role]), ['name' => $role->name, 'is_super' => false])
            ->assertJsonValidationErrors(['is_super' => __('admin::ui.role_last_super')]);
        deleteJson(route('admin.api.records.destroy', ['admin-roles', $role]))->assertForbidden();

        giveRole(createAdminUser('second@example.test'), isSuper: true);

        deleteJson(route('admin.api.records.destroy', ['admin-roles', $role]))->assertNoContent();
    });
});

describe('admin users', function () {
    it('creates an admin with roles', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        $editor = AdminRole::query()->create(['name' => 'Editor', 'permissions' => ['posts.view']]);
        actingAs($admin, 'admin');

        postJson(route('admin.api.records.store', 'admin-users'), [
            'name' => 'Sam',
            'email' => 'sam@example.test',
            'password' => 'long-enough-password',
            'adminRoles' => [$editor->getKey()],
        ])->assertCreated();

        $sam = AdminUser::query()->where('email', 'sam@example.test')->sole();

        expect($sam->adminRoles->pluck('name')->all())->toBe(['Editor'])
            ->and($sam->hasAdminPermission('posts.view'))->toBeTrue();
    });

    it('lets an admin give only roles within their own permissions', function () {
        $manager = roleManager();
        $super = AdminRole::query()->create(['name' => 'Super', 'is_super' => true]);
        $writer = AdminRole::query()->create(['name' => 'Writer', 'permissions' => ['posts.update']]);
        $reader = AdminRole::query()->create(['name' => 'Reader', 'permissions' => ['posts.view']]);
        actingAs($manager, 'admin');

        foreach ([$super, $writer] as $role) {
            postJson(route('admin.api.records.store', 'admin-users'), [
                'name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'long-enough-password', 'adminRoles' => [$role->getKey()],
            ])->assertJsonValidationErrors(['adminRoles' => __('admin::ui.role_not_yours', ['role' => $role->name])]);
        }

        postJson(route('admin.api.records.store', 'admin-users'), [
            'name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'long-enough-password', 'adminRoles' => [$reader->getKey()],
        ])->assertCreated();
    });

    it('refuses to edit or delete an admin with stronger roles', function () {
        $manager = roleManager();
        $owner = createAdminUser('owner@example.test');
        giveRole($owner, isSuper: true);
        actingAs($manager, 'admin');

        putJson(route('admin.api.records.update', ['admin-users', $owner]), ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'taken-over-now'])
            ->assertForbidden();
        deleteJson(route('admin.api.records.destroy', ['admin-users', $owner]))->assertForbidden();
    });

    it('leaves deleting your own account to the account page', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        giveRole(createAdminUser('second@example.test'), isSuper: true);
        actingAs($admin, 'admin');

        deleteJson(route('admin.api.records.destroy', ['admin-users', $admin]))->assertForbidden();
    });

    it('keeps the super role on the last super admin', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        actingAs($admin, 'admin');

        putJson(route('admin.api.records.update', ['admin-users', $admin]), ['name' => 'Admin', 'email' => $admin->email, 'adminRoles' => []])
            ->assertJsonValidationErrors(['adminRoles' => __('admin::ui.role_last_super')]);
    });

    it('deletes another admin and their role assignments', function () {
        $admin = createAdminUser();
        giveRole($admin, isSuper: true);
        $other = createAdminUser('other@example.test');
        giveRole($other, ['posts.view']);
        actingAs($admin, 'admin');

        deleteJson(route('admin.api.records.destroy', ['admin-users', $other]))->assertNoContent();

        expect(DB::table('admin_role_user')->where('admin_user_id', $other->getKey())->exists())->toBeFalse();
    });
});

it('refuses to delete the account of the last super admin', function () {
    $admin = createAdminUser();
    giveRole($admin, isSuper: true);
    createAdminUser('other@example.test');
    actingAs($admin, 'admin');

    getJson(route('admin.api.account.show'))->assertJsonPath('data.can_delete', false);
    deleteJson(route('admin.api.account.destroy'), ['current_password' => 'correct-password'])
        ->assertJsonValidationErrors(['current_password' => __('admin::ui.account_delete_last_super')]);
});
