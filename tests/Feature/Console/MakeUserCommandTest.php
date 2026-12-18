<?php

use Illuminate\Support\Facades\Hash;
use WebtopUs\Admin\Models\AdminUser;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;

it('creates an admin user with a hashed password', function () {
    artisan('admin:make-user', ['--name' => 'Sam', '--email' => 'sam@example.test', '--password' => 'long-enough'])
        ->assertSuccessful();

    $adminUser = AdminUser::query()->sole();

    expect($adminUser->email)->toBe('sam@example.test')
        ->and(Hash::check('long-enough', $adminUser->password))->toBeTrue()
        ->and($adminUser->hasVerifiedEmail())->toBeTrue();
});

it('prompts for values that were not passed', function () {
    artisan('admin:make-user')
        ->expectsQuestion('Name', 'Sam')
        ->expectsQuestion('Email', 'sam@example.test')
        ->expectsQuestion('Password', 'long-enough')
        ->assertSuccessful();

    assertDatabaseCount('admin_users', 1);
});

it('rejects invalid input', function (array $options) {
    createAdminUser('taken@example.test');

    artisan('admin:make-user', [
        '--name' => 'Sam',
        '--email' => 'sam@example.test',
        '--password' => 'long-enough',
        ...$options,
    ])->assertFailed();

    assertDatabaseCount('admin_users', 1);
})->with([
    'email already used' => [['--email' => 'taken@example.test']],
    'email malformed' => [['--email' => 'not-an-email']],
    'password too short' => [['--password' => 'short']],
]);
