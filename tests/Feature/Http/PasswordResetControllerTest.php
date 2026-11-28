<?php

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Sevak88\Admin\AdminServiceProvider;
use Sevak88\Admin\Models\AdminUser;
use Sevak88\Admin\Notifications\ResetAdminPassword;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    Notification::fake();
});

function resetTokenFor(AdminUser $adminUser): string
{
    return Password::broker(AdminServiceProvider::PASSWORD_BROKER)->createToken($adminUser);
}

it('serves the forgot password page under the admin prefix', function () {
    expect(route('admin.password.request', absolute: false))->toBe('/admin-app/forgot-password');

    get(route('admin.password.request'))->assertOk()->assertSee('Reset your password');
});

it('links to the forgot password page from the login page', function () {
    get(route('admin.login'))->assertSee(route('admin.password.request'), false);
});

it('redirects logged in admins away from the forgot password page', function () {
    actingAs(createAdminUser(), 'admin');

    get(route('admin.password.request'))->assertRedirect(route('admin.app'));
});

it('emails a link to the admin reset page', function () {
    $adminUser = createAdminUser();

    from(route('admin.password.request'))
        ->post(route('admin.password.email'), ['email' => 'admin@example.test'])
        ->assertRedirect(route('admin.password.request'))
        ->assertSessionHas('status', __('admin::auth.reset_link_sent'));

    Notification::assertSentTo($adminUser, ResetAdminPassword::class, function (ResetAdminPassword $notification) use ($adminUser): bool {
        $mail = $notification->toMail($adminUser);

        return str_starts_with((string) $mail->actionUrl, url('/admin-app/reset-password/'.$notification->token))
            && str_contains((string) $mail->actionUrl, 'email=admin%40example.test')
            && $mail->subject === __('admin::mail.reset_subject');
    });

    assertDatabaseHas('admin_password_reset_tokens', ['email' => 'admin@example.test']);
});

it('answers the same way for an unknown email, without sending anything', function () {
    from(route('admin.password.request'))
        ->post(route('admin.password.email'), ['email' => 'nobody@example.test'])
        ->assertRedirect(route('admin.password.request'))
        ->assertSessionHas('status', __('admin::auth.reset_link_sent'))
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

it('answers the same way when a link was sent moments ago, without sending another', function () {
    $adminUser = createAdminUser();

    post(route('admin.password.email'), ['email' => 'admin@example.test']);
    post(route('admin.password.email'), ['email' => 'admin@example.test'])
        ->assertSessionHas('status', __('admin::auth.reset_link_sent'))
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($adminUser, ResetAdminPassword::class, 1);
});

it('requires a valid email to send a link', function () {
    post(route('admin.password.email'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
});

it('shows the reset form with the email from the link', function () {
    get(route('admin.password.reset', ['token' => 'abc', 'email' => 'admin@example.test']))
        ->assertOk()
        ->assertSee('value="abc"', false)
        ->assertSee('value="admin@example.test"', false);
});

it('resets the password with a valid token', function () {
    Event::fake([PasswordReset::class]);
    $adminUser = createAdminUser();

    post(route('admin.password.update'), [
        'token' => resetTokenFor($adminUser),
        'email' => 'admin@example.test',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertRedirect(route('admin.login'))->assertSessionHas('status', __('admin::auth.reset_done'));

    expect(Hash::check('brand-new-password', $adminUser->refresh()->getAttribute('password')))->toBeTrue();
    Event::assertDispatched(PasswordReset::class);

    post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'brand-new-password'])
        ->assertRedirect(route('admin.app'));
});

it('verifies the email of an unverified admin who resets the password', function () {
    $adminUser = AdminUser::query()->create(['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'old-password']);

    post(route('admin.password.update'), [
        'token' => resetTokenFor($adminUser),
        'email' => 'sam@example.test',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertRedirect(route('admin.login'));

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeTrue();
});

it('refuses an invalid token and keeps the password', function () {
    $adminUser = createAdminUser();

    from(route('admin.password.reset', ['token' => 'wrong']))
        ->post(route('admin.password.update'), [
            'token' => 'wrong',
            'email' => 'admin@example.test',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])
        ->assertSessionHasErrors(['email' => __('admin::auth.reset_invalid')]);

    expect(Hash::check('correct-password', $adminUser->refresh()->getAttribute('password')))->toBeTrue();
});

it('refuses a token used once already', function () {
    $adminUser = createAdminUser();
    $token = resetTokenFor($adminUser);
    $attributes = ['token' => $token, 'email' => 'admin@example.test', 'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password'];

    post(route('admin.password.update'), $attributes)->assertRedirect(route('admin.login'));
    post(route('admin.password.update'), [...$attributes, 'password' => 'third-password', 'password_confirmation' => 'third-password'])
        ->assertSessionHasErrors('email');
});

it('requires a confirmed password that meets the default rules', function (array $passwords) {
    $adminUser = createAdminUser();

    post(route('admin.password.update'), ['token' => resetTokenFor($adminUser), 'email' => 'admin@example.test', ...$passwords])
        ->assertSessionHasErrors('password');
})->with([
    'mismatch' => [['password' => 'brand-new-password', 'password_confirmation' => 'other-password']],
    'too short' => [['password' => 'short', 'password_confirmation' => 'short']],
]);

describe('when password reset is disabled', function () {
    beforeEach(function () {
        config()->set('admin.password_reset.enabled', false);
    });

    it('returns 404 for every reset page', function () {
        get(route('admin.password.request'))->assertNotFound();
        post(route('admin.password.email'), ['email' => 'admin@example.test'])->assertNotFound();
        get(route('admin.password.reset', ['token' => 'abc']))->assertNotFound();
        post(route('admin.password.update'))->assertNotFound();
    });

    it('hides the link on the login page', function () {
        get(route('admin.login'))->assertDontSee(route('admin.password.request'), false);
    });
});
