<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\TwoFactor\Totp;
use WebtopUs\Admin\TwoFactor\TwoFactor;
use WebtopUs\Admin\TwoFactor\TwoFactorMethod;

/**
 * Turning the second login step on and off from the account page, with the method set in the config.
 *
 * Turning it on is two requests: start, with the current password, then
 * confirm, with a first code, so nobody is locked out by a setup they never
 * finished. Until then, the new secret lives only in the session.
 */
class AccountTwoFactorController
{
    public const string SETUP_KEY = 'admin_two_factor_setup';

    public const string SETUP_CODE_KEY = 'admin_two_factor_setup_code';

    private const int SETUP_MINUTES = 15;

    private const int MAX_FAILED_ATTEMPTS = 5;

    /**
     * The account page's view of the admin's setup.
     *
     * @return array{available: bool, method: string|null, enabled: bool, enabled_method: string|null, recovery_codes_left: int}
     */
    public static function state(Model $user): array
    {
        $isAvailable = TwoFactor::isEnabled();
        $enabledMethod = TwoFactor::methodOf($user);

        return [
            'available' => $isAvailable,
            'method' => $isAvailable ? TwoFactor::configuredMethod()->value : null,
            'enabled' => $enabledMethod !== null,
            'enabled_method' => $enabledMethod?->value,
            'recovery_codes_left' => $enabledMethod === null ? 0 : TwoFactor::recoveryCodesLeft($user),
        ];
    }

    /**
     * Begin turning it on: a QR code for an authenticator app, or an emailed code.
     *
     * @throws ValidationException When the password is wrong, or it is already on.
     */
    public function start(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->validatePassword($request);

        if (TwoFactor::methodOf($user) !== null) {
            throw ValidationException::withMessages(['two_factor' => __('admin::ui.two_factor_already_on')]);
        }

        $method = TwoFactor::configuredMethod();
        $secret = $method === TwoFactorMethod::Authenticator ? Totp::generateSecret() : null;

        $request->session()->put(self::SETUP_KEY, [
            'user_id' => $user->getKey(),
            'method' => $method->value,
            'secret' => $secret === null ? null : Crypt::encryptString($secret),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::SETUP_MINUTES)->getTimestamp(),
        ]);

        if ($method === TwoFactorMethod::Email) {
            TwoFactor::sendEmailCode($user, $request->session(), self::SETUP_CODE_KEY);

            return response()->json([
                'data' => ['method' => $method->value, 'email' => $user->getAttribute('email')],
                'message' => __('admin::ui.two_factor_code_sent', ['email' => $user->getAttribute('email')]),
            ]);
        }

        $uri = TwoFactor::provisioningUri($user, (string) $secret);

        return response()->json([
            'data' => ['method' => $method->value, 'secret' => $secret, 'uri' => $uri, 'qr_svg' => TwoFactor::qrCodeSvg($uri)],
        ]);
    }

    /**
     * Email a new setup code, at most once a minute.
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $setup = $this->setup($request, $user);

        abort_if($setup === null || $setup['method'] !== TwoFactorMethod::Email->value, 404);

        $wasSent = RateLimiter::attempt(
            'admin-two-factor-setup-resend|'.$user->getKey(),
            1,
            fn () => TwoFactor::sendEmailCode($user, $request->session(), self::SETUP_CODE_KEY),
            60,
        );

        return response()->json(['message' => __($wasSent ? 'admin::ui.two_factor_code_sent' : 'admin::ui.two_factor_resend_wait', ['email' => $user->getAttribute('email')])]);
    }

    /**
     * Finish turning it on with a first code, and show the recovery codes once.
     *
     * @throws ValidationException When the code is wrong, or the setup expired or failed too often.
     */
    public function confirm(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validate(['code' => ['required', 'string', 'max:32']], attributes: ['code' => (string) __('admin::ui.two_factor_code')]);
        $setup = $this->setup($request, $user);

        if ($setup === null) {
            throw ValidationException::withMessages(['code' => __('admin::ui.two_factor_setup_expired')]);
        }

        $method = TwoFactorMethod::from($setup['method']);
        $secret = is_string($setup['secret']) ? Crypt::decryptString($setup['secret']) : null;
        $step = null;

        $isValid = $method === TwoFactorMethod::Email
            ? TwoFactor::verifyEmailCode($request->session(), self::SETUP_CODE_KEY, $validated['code'])
            : ($step = Totp::verify((string) $secret, $validated['code'])) !== null;

        if (! $isValid) {
            $attempts = $setup['attempts'] + 1;

            if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                $this->forgetSetup($request);

                throw ValidationException::withMessages(['code' => __('admin::ui.two_factor_setup_expired')]);
            }

            $request->session()->put(self::SETUP_KEY.'.attempts', $attempts);

            throw ValidationException::withMessages(['code' => __('admin::auth.two_factor_invalid')]);
        }

        $recoveryCodes = TwoFactor::enable($user, $method, $secret, $step);
        $this->forgetSetup($request);

        return response()->json([
            'data' => self::state($user),
            'recovery_codes' => $recoveryCodes,
            'message' => __('admin::ui.two_factor_enabled'),
        ]);
    }

    /**
     * Replace the recovery codes, which ends the old ones.
     */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->validatePassword($request);

        abort_if(TwoFactor::methodOf($user) === null, 404);

        return response()->json([
            'data' => self::state($user),
            'recovery_codes' => TwoFactor::regenerateRecoveryCodes($user),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->validatePassword($request);

        TwoFactor::disable($user);
        $this->forgetSetup($request);

        return response()->json(['data' => self::state($user), 'message' => __('admin::ui.two_factor_disabled')]);
    }

    /**
     * The setup this admin started, while it has not expired.
     *
     * @return array{user_id: mixed, method: string, secret: string|null, attempts: int, expires_at: int}|null
     */
    private function setup(Request $request, Model $user): ?array
    {
        $setup = $request->session()->get(self::SETUP_KEY);

        if (! is_array($setup) || ($setup['user_id'] ?? null) !== $user->getKey() || ! is_int($setup['expires_at'] ?? null) || $setup['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        /** @var array{user_id: mixed, method: string, secret: string|null, attempts: int, expires_at: int} $setup */
        return $setup;
    }

    private function forgetSetup(Request $request): void
    {
        $request->session()->forget([self::SETUP_KEY, self::SETUP_CODE_KEY]);
    }

    private function validatePassword(Request $request): void
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'current_password:'.config('admin.guard')]],
            attributes: ['current_password' => (string) __('admin::ui.account_current_password')],
        );
    }

    /**
     * Every route is off unless the account page and two-factor authentication are on. Checked at runtime, for cached routes.
     */
    private function user(Request $request): Model
    {
        abort_unless(config('admin.account.enabled') && TwoFactor::isEnabled(), 404);

        $user = $request->user();

        abort_unless($user instanceof Model, 404);

        return $user;
    }
}
