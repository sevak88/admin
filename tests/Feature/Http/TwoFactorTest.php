<?php

use Illuminate\Support\Facades\Notification;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Notifications\TwoFactorCode;
use WebtopUs\Admin\TwoFactor\Totp;
use WebtopUs\Admin\TwoFactor\TwoFactor;
use WebtopUs\Admin\TwoFactor\TwoFactorMethod;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

const TWO_FACTOR_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

beforeEach(function () {
    config()->set('admin.two_factor.enabled', true);
    config()->set('admin.two_factor.method', 'authenticator');
    $this->freezeTime();
    Notification::fake();
});

/**
 * An admin who turned on the second step, with their recovery codes.
 *
 * @return array{0: AdminUser, 1: list<string>}
 */
function twoFactorAdmin(TwoFactorMethod $method = TwoFactorMethod::Authenticator): array
{
    $user = createAdminUser();
    $codes = TwoFactor::enable($user, $method, $method === TwoFactorMethod::Authenticator ? TWO_FACTOR_SECRET : null);

    return [$user->fresh() ?? $user, $codes];
}

function currentCode(int $stepOffset = 0): string
{
    return Totp::code(TWO_FACTOR_SECRET, Totp::step() + $stepOffset);
}

function logInWithPassword(): void
{
    post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password'])
        ->assertRedirect(route('admin.two-factor.challenge'));
}

/**
 * The code in the last email sent to an address.
 */
function emailedCode(): string
{
    $code = null;

    Notification::assertSentOnDemand(TwoFactorCode::class, function (TwoFactorCode $notification) use (&$code): bool {
        $code = $notification->code;

        return true;
    });

    return (string) $code;
}

describe('codes', function () {
    it('matches the RFC 6238 test values', function () {
        $secret = Totp::base32Encode('12345678901234567890');

        expect($secret)->toBe('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
            ->and(Totp::code($secret, Totp::step(59)))->toBe('287082')
            ->and(Totp::code($secret, Totp::step(1111111109)))->toBe('081804')
            ->and(Totp::base32Decode($secret))->toBe('12345678901234567890');
    });

    it('accepts one step of clock drift, and refuses older or used steps', function () {
        $now = Totp::step();

        expect(Totp::verify(TWO_FACTOR_SECRET, currentCode(-1)))->toBe($now - 1)
            ->and(Totp::verify(TWO_FACTOR_SECRET, currentCode(1)))->toBe($now + 1)
            ->and(Totp::verify(TWO_FACTOR_SECRET, currentCode(-2)))->toBeNull()
            ->and(Totp::verify(TWO_FACTOR_SECRET, currentCode(), lastUsedStep: $now))->toBeNull()
            ->and(Totp::verify(TWO_FACTOR_SECRET, 'abcdef'))->toBeNull();
    });

    it('stores the secret encrypted and the recovery codes hashed', function () {
        [$user, $codes] = twoFactorAdmin();

        expect($user->getRawOriginal('two_factor_secret'))->not->toContain(TWO_FACTOR_SECRET)
            ->and($user->getRawOriginal('two_factor_recovery_codes'))->not->toContain($codes[0])
            ->and($codes)->toHaveCount(8)
            ->and($user->toArray())->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes']);
    });
});

describe('login with an authenticator app', function () {
    it('asks for a code after the password, and logs in only when it matches', function () {
        [$user] = twoFactorAdmin();

        logInWithPassword();
        assertGuest('admin');

        get(route('admin.two-factor.challenge'))->assertOk()->assertSee('Enter the 6-digit code from your authenticator app.');

        post(route('admin.two-factor.verify'), ['code' => currentCode()])->assertRedirect(route('admin.app'));

        assertAuthenticatedAs($user, 'admin');
    });

    it('refuses a wrong code and stays logged out', function () {
        twoFactorAdmin();
        logInWithPassword();

        post(route('admin.two-factor.verify'), ['code' => '000000'])
            ->assertRedirect(route('admin.two-factor.challenge'))
            ->assertSessionHasErrors(['code' => 'This code is not valid. Check it and try again.']);

        assertGuest('admin');
    });

    it('refuses a code that was already used', function () {
        twoFactorAdmin();
        $code = currentCode();

        logInWithPassword();
        post(route('admin.two-factor.verify'), ['code' => $code])->assertRedirect(route('admin.app'));
        post(route('admin.logout'));

        logInWithPassword();
        post(route('admin.two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        assertGuest('admin');
    });

    it('blocks the challenge after five wrong codes', function () {
        twoFactorAdmin();
        logInWithPassword();

        foreach (range(1, 5) as $attempt) {
            post(route('admin.two-factor.verify'), ['code' => '000000']);
        }

        post(route('admin.two-factor.verify'), ['code' => currentCode()])
            ->assertSessionHasErrors(['code' => __('admin::auth.throttle', ['seconds' => 60])]);
        assertGuest('admin');
    });

    it('logs in with a recovery code once', function () {
        [$user, $codes] = twoFactorAdmin();

        logInWithPassword();
        get(route('admin.two-factor.challenge', ['recovery' => 1]))->assertSee('Recovery code');
        post(route('admin.two-factor.verify'), ['recovery_code' => strtoupper($codes[0])])->assertRedirect(route('admin.app'));

        assertAuthenticatedAs($user, 'admin');
        expect(TwoFactor::recoveryCodesLeft($user->fresh() ?? $user))->toBe(7);

        post(route('admin.logout'));
        logInWithPassword();
        post(route('admin.two-factor.verify'), ['recovery_code' => $codes[0]])
            ->assertRedirect(route('admin.two-factor.challenge', ['recovery' => 1]))
            ->assertSessionHasErrors('recovery_code');
    });

    it('starts over when the challenge takes longer than ten minutes', function () {
        twoFactorAdmin();
        logInWithPassword();

        $this->travel(11)->minutes();

        post(route('admin.two-factor.verify'), ['code' => currentCode()])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHas('status', 'The login took too long. Log in again.');
        assertGuest('admin');
    });

    it('sends the challenge back to login without a password first', function () {
        get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.login'));
        post(route('admin.two-factor.verify'), ['code' => '123456'])->assertRedirect(route('admin.login'));
    });

    it('never reaches the challenge with a wrong password', function () {
        twoFactorAdmin();

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('admin::auth.failed')]);

        get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.login'));
    });

    it('logs in with the password alone while two-factor is off in the config', function () {
        [$user] = twoFactorAdmin();
        config()->set('admin.two_factor.enabled', false);

        post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'correct-password'])
            ->assertRedirect(route('admin.app'));

        assertAuthenticatedAs($user, 'admin');
    });

    it('keeps the admin method when the config changes method', function () {
        [$user] = twoFactorAdmin();
        config()->set('admin.two_factor.method', 'email');

        logInWithPassword();
        post(route('admin.two-factor.verify'), ['code' => currentCode()])->assertRedirect(route('admin.app'));

        assertAuthenticatedAs($user, 'admin');
        Notification::assertNothingSent();
    });
});

describe('login with an emailed code', function () {
    it('emails a code and logs in with it', function () {
        [$user] = twoFactorAdmin(TwoFactorMethod::Email);

        logInWithPassword();
        get(route('admin.two-factor.challenge'))->assertSee('We emailed a 6-digit code to admin@example.test');

        post(route('admin.two-factor.verify'), ['code' => emailedCode()])->assertRedirect(route('admin.app'));

        assertAuthenticatedAs($user, 'admin');
    });

    it('refuses an emailed code after it expires', function () {
        twoFactorAdmin(TwoFactorMethod::Email);
        config()->set('admin.two_factor.email_code_expire', 5);
        logInWithPassword();
        $code = emailedCode();

        $this->travel(6)->minutes();

        post(route('admin.two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        assertGuest('admin');
    });

    it('emails a new code at most once a minute', function () {
        twoFactorAdmin(TwoFactorMethod::Email);
        logInWithPassword();

        post(route('admin.two-factor.resend'))->assertSessionHas('status', 'We emailed you a new code.');
        post(route('admin.two-factor.resend'))->assertSessionHas('status', __('admin::auth.two_factor_resend_wait'));

        Notification::assertSentOnDemandTimes(TwoFactorCode::class, 2);
    });
});

describe('account', function () {
    it('starts with a QR code, and turns on with a first code', function () {
        $user = createAdminUser();
        actingAs($user, 'admin');

        getJson(route('admin.api.account.show'))->assertJsonPath('data.two_factor', [
            'available' => true, 'method' => 'authenticator', 'enabled' => false, 'enabled_method' => null, 'recovery_codes_left' => 0,
        ]);

        $setup = postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])
            ->assertOk()
            ->assertJsonPath('data.method', 'authenticator')
            ->json('data');

        expect($setup['qr_svg'])->toStartWith('<svg')
            ->and($setup['uri'])->toStartWith('otpauth://totp/')
            ->and($user->fresh()?->getAttribute('two_factor_secret'))->toBeNull();

        postJson(route('admin.api.account.two-factor.confirm'), ['code' => Totp::code($setup['secret'], Totp::step())])
            ->assertOk()
            ->assertJsonCount(8, 'recovery_codes')
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.enabled_method', 'authenticator')
            ->assertJsonPath('data.recovery_codes_left', 8);

        expect(TwoFactor::methodOf($user->fresh() ?? $user))->toBe(TwoFactorMethod::Authenticator);
    });

    it('starts over after five wrong setup codes', function () {
        actingAs(createAdminUser(), 'admin');
        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])->assertOk();

        foreach (range(1, 4) as $attempt) {
            postJson(route('admin.api.account.two-factor.confirm'), ['code' => '000000'])
                ->assertJsonValidationErrors(['code' => 'This code is not valid. Check it and try again.']);
        }

        postJson(route('admin.api.account.two-factor.confirm'), ['code' => '000000'])
            ->assertJsonValidationErrors(['code' => __('admin::ui.two_factor_setup_expired')]);
        postJson(route('admin.api.account.two-factor.confirm'), ['code' => currentCode()])
            ->assertJsonValidationErrors(['code' => __('admin::ui.two_factor_setup_expired')]);
    });

    it('turns on email codes with an emailed first code', function () {
        config()->set('admin.two_factor.method', 'email');
        $user = createAdminUser();
        actingAs($user, 'admin');

        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])
            ->assertOk()
            ->assertJsonPath('data', ['method' => 'email', 'email' => 'admin@example.test']);

        postJson(route('admin.api.account.two-factor.confirm'), ['code' => emailedCode()])
            ->assertOk()
            ->assertJsonPath('data.enabled_method', 'email');
    });

    it('needs the current password to start, to make new recovery codes and to turn off', function () {
        twoFactorAdmin();
        actingAs(AdminUser::query()->firstOrFail(), 'admin');

        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'wrong'])->assertJsonValidationErrors('current_password');
        postJson(route('admin.api.account.two-factor.recovery-codes'), ['current_password' => 'wrong'])->assertJsonValidationErrors('current_password');
        deleteJson(route('admin.api.account.two-factor.destroy'), ['current_password' => 'wrong'])->assertJsonValidationErrors('current_password');
    });

    it('refuses to start again while it is on', function () {
        twoFactorAdmin();
        actingAs(AdminUser::query()->firstOrFail(), 'admin');

        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])
            ->assertJsonValidationErrors(['two_factor' => __('admin::ui.two_factor_already_on')]);
    });

    it('replaces the recovery codes', function () {
        [$user, $oldCodes] = twoFactorAdmin();
        actingAs($user, 'admin');

        $newCodes = postJson(route('admin.api.account.two-factor.recovery-codes'), ['current_password' => 'correct-password'])
            ->assertOk()
            ->json('recovery_codes');

        $fresh = $user->fresh() ?? $user;

        expect($newCodes)->toHaveCount(8)
            ->and(TwoFactor::useRecoveryCode($fresh, $oldCodes[0]))->toBeFalse()
            ->and(TwoFactor::useRecoveryCode($fresh, $newCodes[0]))->toBeTrue();
    });

    it('turns off', function () {
        [$user] = twoFactorAdmin();
        actingAs($user, 'admin');

        deleteJson(route('admin.api.account.two-factor.destroy'), ['current_password' => 'correct-password'])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        expect(TwoFactor::methodOf($user->fresh() ?? $user))->toBeNull()
            ->and($user->fresh()?->getAttribute('two_factor_secret'))->toBeNull();
    });

    it('has no two-factor routes while it is off in the config', function () {
        config()->set('admin.two_factor.enabled', false);
        actingAs(createAdminUser(), 'admin');

        getJson(route('admin.api.account.show'))->assertJsonPath('data.two_factor.available', false);
        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])->assertNotFound();
        postJson(route('admin.api.account.two-factor.confirm'), ['code' => '123456'])->assertNotFound();
    });

    it('refuses guests', function () {
        postJson(route('admin.api.account.two-factor.start'), ['current_password' => 'correct-password'])->assertUnauthorized();
    });
});

describe('reset command', function () {
    it('turns two-factor off for a locked out admin', function () {
        [$user] = twoFactorAdmin();

        $this->artisan('admin:reset-two-factor', ['email' => 'admin@example.test'])
            ->expectsOutputToContain('Turned off two-factor authentication for [admin@example.test]')
            ->assertSuccessful();

        expect(TwoFactor::methodOf($user->fresh() ?? $user))->toBeNull();

        $this->artisan('admin:reset-two-factor', ['email' => 'admin@example.test'])
            ->expectsOutputToContain('already off')
            ->assertSuccessful();
    });

    it('fails for an unknown email', function () {
        $this->artisan('admin:reset-two-factor', ['email' => 'nobody@example.test'])->assertFailed();
    });
});
