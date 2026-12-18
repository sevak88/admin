<?php

use WebtopUs\Admin\Models\AdminRole;
use WebtopUs\Admin\Roles\Roles;

use function Pest\Laravel\artisan;

it('creates the super admin role and gives it to every admin while nobody has one', function () {
    $first = createAdminUser('first@example.test');
    $second = createAdminUser('second@example.test');

    artisan('admin:roles')
        ->expectsOutputToContain('ADMIN_ROLES=true')
        ->assertSuccessful();

    expect(AdminRole::query()->where('is_super', true)->count())->toBe(1)
        ->and($first->isSuperAdmin())->toBeTrue()
        ->and($second->isSuperAdmin())->toBeTrue();
});

it('changes nothing when run again, and gives the role to --email', function () {
    $first = createAdminUser('first@example.test');
    artisan('admin:roles')->assertSuccessful();
    $later = createAdminUser('later@example.test');
    $other = createAdminUser('other@example.test');

    artisan('admin:roles')->assertSuccessful();

    expect(AdminRole::query()->count())->toBe(1)
        ->and($later->isSuperAdmin())->toBeFalse();

    artisan('admin:roles', ['--email' => ['later@example.test']])->assertSuccessful();

    expect(Roles::superAdminKeys())->toEqualCanonicalizing([(string) $first->getKey(), (string) $later->getKey()])
        ->and($other->isSuperAdmin())->toBeFalse();
});

it('fails for an unknown email', function () {
    artisan('admin:roles', ['--email' => ['nobody@example.test']])->assertFailed();

    expect(AdminRole::query()->count())->toBe(0);
});

it('picks a free name when a role is already called Super admin', function () {
    AdminRole::query()->create(['name' => 'Super admin', 'is_super' => false]);

    artisan('admin:roles')->assertSuccessful();

    expect(AdminRole::query()->where('is_super', true)->sole()->name)->toBe('Super admin 2');
});

it('gives the very first account the super admin role', function () {
    artisan('admin:make-user', ['--name' => 'Sam', '--email' => 'sam@example.test', '--password' => 'long-enough'])->assertSuccessful();
    artisan('admin:make-user', ['--name' => 'Kim', '--email' => 'kim@example.test', '--password' => 'long-enough'])->assertSuccessful();

    expect(Roles::superAdminKeys())->toHaveCount(1);

    artisan('admin:make-user', ['--name' => 'Lee', '--email' => 'lee@example.test', '--password' => 'long-enough', '--super' => true])->assertSuccessful();

    expect(Roles::superAdminKeys())->toHaveCount(2);
});
