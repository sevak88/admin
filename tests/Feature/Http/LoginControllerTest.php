<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

it('serves the login page under the admin prefix', function () {
    expect(route('admin.login', absolute: false))->toBe('/admin-app/login');

    get(route('admin.login'))->assertOk()->assertSee('Log in to');
});

it('shows the default logo without a brand logo', function () {
    get(route('admin.login'))
        ->assertSee('data-admin-default-logo', false)
        ->assertDontSee('<img', false);
});

it('replaces the default logo with the brand logo', function (string $key) {
    config()->set("admin.brand.{$key}", 'images/logo.svg');

    get(route('admin.login'))
        ->assertSee('<img src="'.asset('images/logo.svg').'"', false)
        ->assertDontSee('data-admin-default-logo', false);
})->with(['logo', 'logo_dark']);

it('shows one logo when the brand sets one', function () {
    config()->set('admin.brand.logo', 'images/logo.svg');

    $content = (string) get(route('admin.login'))->getContent();

    expect(substr_count($content, '<img src="'.asset('images/logo.svg').'" alt=""'))->toBe(1)
        ->and($content)->not->toContain('data-admin-logo');
});

it('shows a logo for each theme when the brand sets both', function () {
    config()->set('admin.brand.logo', 'images/logo.svg');
    config()->set('admin.brand.logo_dark', 'images/logo-dark.svg');

    get(route('admin.login'))
        ->assertSee('<img src="'.asset('images/logo.svg').'" alt="" data-admin-logo="light"', false)
        ->assertSee('<img src="'.asset('images/logo-dark.svg').'" alt="" data-admin-logo="dark"', false);
});

it('marks every login input for the admin input components', function () {
    $content = (string) get(route('admin.login'))->getContent();

    expect(substr_count($content, '<div data-admin-input'))->toBe(2)
        ->and(substr_count($content, '<input'))->toBe(3);
});

it('keeps the submitted email in the input after a failed login', function () {
    withSession(['_old_input' => ['email' => 'sam@example.test']])
        ->get(route('admin.login'))
        ->assertSee('value="sam@example.test"', false);
});

it('marks an input with an error and links its message', function () {
    withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['email' => ['These credentials do not match.']]))])
        ->get(route('admin.login'))
        ->assertSee('aria-invalid="true" aria-describedby="email-error"', false)
        ->assertSee('<p id="email-error" class="mt-1 text-sm text-danger">These credentials do not match.</p>', false);
});

it('redirects logged in admins away from the login page', function () {
    actingAs(createAdminUser(), 'admin');

    get(route('admin.login'))->assertRedirect(route('admin.app'));
});

it('logs in with the admin guard only', function () {
    $admin = createAdminUser();

    post(route('admin.login.store'), ['email' => $admin->email, 'password' => 'correct-password'])
        ->assertRedirect(route('admin.app'));

    assertAuthenticatedAs($admin, 'admin');
    assertGuest('web');
});

it('returns to the admin page the guest first requested', function () {
    createAdminUser();
    $requestedUrl = url('/admin-app/resources/posts');

    withSession(['url.intended' => $requestedUrl])
        ->post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password'])
        ->assertRedirect($requestedUrl);
});

it('ignores a saved URL outside the admin', function () {
    createAdminUser();

    withSession(['url.intended' => url('/dashboard')])
        ->post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password'])
        ->assertRedirect(route('admin.app'));
});

it('rejects a wrong password', function () {
    createAdminUser();

    post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);

    assertGuest('admin');
});

it('rejects host application users', function () {
    $hostUser = User::named('editor');
    $hostUser->forceFill(['password' => bcrypt('correct-password')])->save();

    post(route('admin.login.store'), ['email' => $hostUser->getAttribute('email'), 'password' => 'correct-password'])
        ->assertSessionHasErrors('email');

    assertGuest('admin');
});

it('requires an email and password', function () {
    post(route('admin.login.store'), [])->assertSessionHasErrors(['email', 'password']);
});

it('blocks correct credentials after five failed attempts', function () {
    createAdminUser();
    $wrongCredentials = ['email' => 'admin@example.test', 'password' => 'wrong-password'];

    foreach (range(1, 5) as $attempt) {
        post(route('admin.login.store'), $wrongCredentials)
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
    }

    $response = post(route('admin.login.store'), [...$wrongCredentials, 'password' => 'correct-password']);

    expect(session('errors')->first('email'))->toStartWith('Too many login attempts.');
    $response->assertSessionHasErrors('email');
    assertGuest('admin');
});

it('does not count successful logins toward the limit', function () {
    createAdminUser();
    $credentials = ['email' => 'admin@example.test', 'password' => 'correct-password'];

    foreach (range(1, 6) as $attempt) {
        post(route('admin.login.store'), $credentials)->assertRedirect();
        post(route('admin.logout'));
    }

    post(route('admin.login.store'), $credentials)->assertSessionHasNoErrors();
    assertAuthenticated('admin');
});

it('clears failed attempts after a successful login', function () {
    createAdminUser();
    $wrongCredentials = ['email' => 'admin@example.test', 'password' => 'wrong-password'];

    foreach (range(1, 4) as $attempt) {
        post(route('admin.login.store'), $wrongCredentials);
    }

    post(route('admin.login.store'), [...$wrongCredentials, 'password' => 'correct-password']);
    post(route('admin.logout'));

    foreach (range(1, 4) as $attempt) {
        post(route('admin.login.store'), $wrongCredentials);
    }

    post(route('admin.login.store'), [...$wrongCredentials, 'password' => 'correct-password']);
    assertAuthenticated('admin');
});

it('logs out of the admin and keeps the host application login', function () {
    $hostUser = User::named('editor');
    Auth::guard('web')->login($hostUser);
    actingAs(createAdminUser(), 'admin');

    post(route('admin.logout'))->assertRedirect(route('admin.login'));

    assertGuest('admin');
    assertAuthenticatedAs($hostUser, 'web');
});

it('offers the theme switcher on the login page', function () {
    get(route('admin.login'))
        ->assertSee('window.AdminTheme', false)
        ->assertSee('Switch between light and dark');
});
