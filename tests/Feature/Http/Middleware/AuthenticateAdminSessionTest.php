<?php

use Illuminate\Support\Facades\Auth;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withSession;

it('remembers the password hash of a login that has none', function () {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    getJson(route('admin.api.account.show'))->assertOk();

    expect(session('password_hash_admin'))->toBe(Auth::guard('admin')->hashPasswordForCookie($adminUser->password));
});

it('logs out an admin whose password changed in another browser', function () {
    actingAs(createAdminUser(), 'admin');

    withSession(['password_hash_admin' => 'a-hash-from-before-the-change'])
        ->getJson(route('admin.api.account.show'))
        ->assertUnauthorized();

    assertGuest('admin');
});

it('sends a browser with a stale login to the login page', function () {
    actingAs(createAdminUser(), 'admin');

    withSession(['password_hash_admin' => 'a-hash-from-before-the-change'])
        ->get(route('admin.app'))
        ->assertRedirect(route('admin.login'));
});

it('keeps the host login when it logs out a stale admin login', function () {
    $hostUser = User::named('editor');
    Auth::guard('web')->login($hostUser);
    actingAs(createAdminUser(), 'admin');

    withSession(['password_hash_admin' => 'a-hash-from-before-the-change'])
        ->getJson(route('admin.api.account.show'))
        ->assertUnauthorized();

    expect(Auth::guard('web')->user()?->is($hostUser))->toBeTrue()
        ->and(session()->has('_token'))->toBeTrue();
});

it('also checks the email verification pages', function () {
    actingAs(createAdminUser(), 'admin');

    withSession(['password_hash_admin' => 'a-hash-from-before-the-change'])
        ->get(route('admin.verification.notice'))
        ->assertRedirect(route('admin.login'));
});
