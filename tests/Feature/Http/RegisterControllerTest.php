<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Sevak88\Admin\Models\AdminUser;
use Sevak88\Admin\Notifications\VerifyAdminEmail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

function validRegistration(array $overrides = []): array
{
    return [
        'name' => 'Sam',
        'email' => 'sam@example.test',
        'password' => 'long-enough',
        'password_confirmation' => 'long-enough',
        ...$overrides,
    ];
}

describe('when registration is disabled', function () {
    it('is disabled by default', function () {
        expect(config('admin.registration.enabled'))->toBeFalse()
            ->and(config('admin.registration.email_verification'))->toBeTrue();
    });

    it('returns 404 for the registration page', function () {
        get(route('admin.register'))->assertNotFound();
    });

    it('returns 404 for registration attempts and creates nothing', function () {
        post(route('admin.register.store'), validRegistration())->assertNotFound();

        assertDatabaseCount('admin_users', 0);
    });

    it('does not link to registration from the login page', function () {
        get(route('admin.login'))->assertDontSee('Create an account');
    });
});

describe('when registration is enabled', function () {
    beforeEach(function () {
        config()->set('admin.registration.enabled', true);
        Notification::fake();
    });

    it('serves the registration page under the admin prefix', function () {
        expect(route('admin.register', absolute: false))->toBe('/admin-app/register');

        get(route('admin.register'))->assertOk()->assertSee('Create your account');
    });

    it('marks every registration input for the admin input components', function () {
        $content = (string) get(route('admin.register'))->getContent();

        expect(substr_count($content, '<div data-admin-input'))->toBe(4)
            ->and($content)->toContain('name="password_confirmation"');
    });

    it('links to registration from the login page', function () {
        get(route('admin.login'))->assertSee('Create an account');
    });

    it('redirects logged in admins away from the registration page', function () {
        actingAs(createAdminUser(), 'admin');

        get(route('admin.register'))->assertRedirect(route('admin.app'));
    });

    it('creates an unverified user and sends the verification email', function () {
        post(route('admin.register.store'), validRegistration())
            ->assertRedirect(route('admin.verification.notice'));

        $adminUser = AdminUser::query()->sole();

        expect($adminUser->hasVerifiedEmail())->toBeFalse()
            ->and(Hash::check('long-enough', $adminUser->password))->toBeTrue();

        assertAuthenticatedAs($adminUser, 'admin');
        assertGuest('web');
        Notification::assertSentTo($adminUser, VerifyAdminEmail::class);
    });

    it('skips the email when verification is disabled', function () {
        config()->set('admin.registration.email_verification', false);

        post(route('admin.register.store'), validRegistration())->assertRedirect(route('admin.app'));

        Notification::assertNothingSent();
    });

    it('rejects invalid registrations', function (array $overrides, string $errorKey) {
        createAdminUser('taken@example.test');

        post(route('admin.register.store'), validRegistration($overrides))->assertSessionHasErrors($errorKey);

        assertDatabaseCount('admin_users', 1);
        Notification::assertNothingSent();
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'malformed email' => [['email' => 'not-an-email'], 'email'],
        'email already used' => [['email' => 'taken@example.test'], 'email'],
        'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
        'password not confirmed' => [['password_confirmation' => 'different-one'], 'password'],
    ]);

    it('ignores an attempt to mark the account verified', function () {
        post(route('admin.register.store'), validRegistration(['email_verified_at' => now()->toDateTimeString()]));

        expect(AdminUser::query()->sole()->hasVerifiedEmail())->toBeFalse();
    });

    it('limits registration attempts', function () {
        foreach (range(1, 10) as $attempt) {
            post(route('admin.register.store'), validRegistration(['email' => 'bad']));
        }

        post(route('admin.register.store'), validRegistration())->assertTooManyRequests();

        assertDatabaseMissing('admin_users', ['email' => 'sam@example.test']);
    });
});
