<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use WebtopUs\Admin\AdminServiceProvider;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Support\Turnstile;

use function Pest\Laravel\assertAuthenticated;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('admin.turnstile.site_key', 'site-key');
    config()->set('admin.turnstile.secret_key', 'secret-key');
    config()->set('admin.registration.enabled', true);
});

/**
 * @param  array<string, mixed>  $answer
 */
function turnstileAnswers(array $answer, int $status = 200): void
{
    Http::fake(['challenges.cloudflare.com/*' => Http::response($answer, $status)]);
}

/**
 * Each protected form with input that passes everything but the check.
 *
 * @return array<string, array{string, string, array<string, string>}>
 */
dataset('protected forms', [
    'login' => ['login', 'admin.login.store', ['email' => 'admin@example.test', 'password' => 'correct-password']],
    'register' => ['register', 'admin.register.store', ['name' => 'New', 'email' => 'new@example.test', 'password' => 'long-password', 'password_confirmation' => 'long-password']],
    'forgot password' => ['forgot-password', 'admin.password.email', ['email' => 'admin@example.test']],
    'reset password' => ['reset-password', 'admin.password.update', ['token' => 'RESET', 'email' => 'admin@example.test', 'password' => 'another-password', 'password_confirmation' => 'another-password']],
]);

describe('the widget', function () {
    it('shows on each auth page with the site key, and never the secret', function (string $url, string $action) {
        get($url)
            ->assertOk()
            ->assertSee('data-site-key="site-key"', false)
            ->assertSee('data-page-action="'.$action.'"', false)
            ->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertDontSee('secret-key');
    })->with([
        ['/admin/login', 'admin-login'],
        ['/admin/register', 'admin-register'],
        ['/admin/forgot-password', 'admin-forgot-password'],
        ['/admin/reset-password/token', 'admin-reset-password'],
    ]);

    it('loads nothing from Cloudflare unless both keys are set', function (string $missing) {
        config()->set("admin.turnstile.{$missing}", null);

        get(route('admin.login'))->assertOk()->assertDontSee('challenges.cloudflare.com', false);
    })->with(['site_key', 'secret_key']);

    it('shows only on the chosen pages', function () {
        config()->set('admin.turnstile.pages', ['register']);

        get(route('admin.login'))->assertDontSee('data-admin-turnstile', false);
        get(route('admin.register'))->assertSee('data-admin-turnstile', false);
    });
});

describe('the check', function () {
    it('lets a passing token through', function (string $page, string $route, array $input) {
        Notification::fake();
        $admin = createAdminUser();
        $input = str_replace('RESET', Password::broker(AdminServiceProvider::PASSWORD_BROKER)->createToken($admin), $input);
        turnstileAnswers(['success' => true, 'action' => Turnstile::action($page)]);

        post(route($route), [...$input, Turnstile::FIELD => 'token'])->assertSessionHasNoErrors()->assertRedirect();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['secret'] === 'secret-key'
            && $request['response'] === 'token');
    })->with('protected forms');

    it('refuses a missing token without asking Cloudflare', function (string $page, string $route, array $input) {
        Notification::fake();
        $admin = createAdminUser();
        Http::fake();

        from('/admin/login')->post(route($route), $input)->assertRedirect('/admin/login')->assertSessionHasErrors([Turnstile::FIELD]);

        Http::assertNothingSent();
        Notification::assertNothingSent();
        assertGuest('admin');
        expect(AdminUser::query()->count())->toBe(1)
            ->and(Hash::check('correct-password', $admin->refresh()->password))->toBeTrue();
    })->with('protected forms');

    it('refuses a token that is not a short string', function (mixed $token) {
        Http::fake();

        post(route('admin.login.store'), ['email' => 'a@example.test', 'password' => 'x', Turnstile::FIELD => $token])->assertSessionHasErrors([Turnstile::FIELD]);

        Http::assertNothingSent();
    })->with(['a list' => [['token']], 'too long' => [str_repeat('a', 2049)]]);

    it('refuses a token Cloudflare refuses, before the password is checked', function (string $code) {
        createAdminUser();
        turnstileAnswers(['success' => false, 'error-codes' => [$code]]);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'wrong', Turnstile::FIELD => 'token'])
            ->assertSessionHasErrors([Turnstile::FIELD => __('admin::auth.turnstile_failed')])
            ->assertSessionDoesntHaveErrors(['email']);
    })->with(['invalid-input-response', 'timeout-or-duplicate']);

    it('refuses a token made on another form', function () {
        createAdminUser();
        turnstileAnswers(['success' => true, 'action' => 'admin-register']);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password', Turnstile::FIELD => 'token'])->assertSessionHasErrors([Turnstile::FIELD]);

        assertGuest('admin');
    });

    it("accepts the answer of Cloudflare's test keys, which has no action", function () {
        createAdminUser();
        turnstileAnswers(['success' => true, 'hostname' => 'example.com', 'error-codes' => []]);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password', Turnstile::FIELD => 'XXXX.DUMMY.TOKEN.XXXX']);

        assertAuthenticated('admin');
    });

    it('refuses everyone and logs why when the check itself fails', function (array $answer, int $status) {
        createAdminUser();
        Log::spy();
        turnstileAnswers($answer, $status);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password', Turnstile::FIELD => 'token'])
            ->assertSessionHasErrors([Turnstile::FIELD => __('admin::auth.turnstile_unavailable')]);

        assertGuest('admin');
        Log::shouldHaveReceived('error')->once();
    })->with([
        'a wrong secret' => [['success' => false, 'error-codes' => ['invalid-input-secret']], 200],
        'a server error' => [[], 500],
    ]);

    it('refuses everyone when Cloudflare cannot be reached', function () {
        createAdminUser();
        Http::fake(['challenges.cloudflare.com/*' => Http::failedConnection()]);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password', Turnstile::FIELD => 'token'])
            ->assertSessionHasErrors([Turnstile::FIELD => __('admin::auth.turnstile_unavailable')]);

        assertGuest('admin');
    });

    it('does not say whether an email has an account before the check passes', function () {
        createAdminUser();
        Http::fake();

        post(route('admin.register.store'), ['email' => 'admin@example.test'])
            ->assertSessionHasErrors([Turnstile::FIELD])
            ->assertSessionDoesntHaveErrors(['email']);
    });

    it('checks nothing on a page that is left out, or without keys', function (array $config) {
        config()->set($config);
        createAdminUser();
        Http::fake();

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password']);

        assertAuthenticated('admin');
        Http::assertNothingSent();
    })->with([
        [['admin.turnstile.pages' => ['register']]],
        [['admin.turnstile.site_key' => null, 'admin.turnstile.secret_key' => null]],
    ]);

    it('shows the error on the form and keeps the email', function () {
        Http::fake();
        $response = from(route('admin.login'))->followingRedirects()->post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'secret-word']);

        $response->assertSee(__('admin::auth.turnstile_failed'))->assertSee('value="admin@example.test"', false)->assertDontSee('secret-word');
    });
});
