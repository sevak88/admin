<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\TwoFactor\TwoFactor;
use WebtopUs\Admin\TwoFactor\TwoFactorMethod;

/**
 * The second login step, between a correct password and the login.
 *
 * The password step keeps only the admin's key in the session, for a few
 * minutes. Nothing is logged in until a code or a recovery code matches.
 */
class TwoFactorChallengeController
{
    public const string SESSION_KEY = 'admin_two_factor_login';

    public const string EMAIL_CODE_KEY = 'admin_two_factor_login_code';

    private const int PENDING_MINUTES = 10;

    private const int MAX_FAILED_ATTEMPTS = 5;

    /**
     * Start the challenge for an admin whose password was correct, and email the code when they use email.
     */
    public static function begin(Request $request, Model $user): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, [
            'id' => $user->getKey(),
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);

        if (TwoFactor::methodOf($user) === TwoFactorMethod::Email) {
            TwoFactor::sendEmailCode($user, $request->session(), self::EMAIL_CODE_KEY);
        }

        return redirect()->route('admin.two-factor.challenge');
    }

    public function create(Request $request, ViewFactory $views): View|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('admin.login');
        }

        return $views->make('admin::two-factor-challenge', [
            'method' => TwoFactor::methodOf($user),
            'email' => $user->getAttribute('email'),
            'usesRecoveryCode' => $request->boolean('recovery'),
        ]);
    }

    /**
     * Check the code, or a recovery code, then log in.
     *
     * @throws ValidationException When the code is wrong, or after too many wrong codes.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('admin.login')->with('status', __('admin::auth.two_factor_expired'));
        }

        $usesRecoveryCode = $request->filled('recovery_code');
        $field = $usesRecoveryCode ? 'recovery_code' : 'code';
        $validated = $request->validate([$field => ['required', 'string', 'max:32']]);
        $rateLimitKey = 'admin-two-factor|'.$user->getKey();

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_FAILED_ATTEMPTS)) {
            throw ValidationException::withMessages([
                $field => __('admin::auth.throttle', ['seconds' => RateLimiter::availableIn($rateLimitKey)]),
            ])->redirectTo($this->challengeUrl($usesRecoveryCode));
        }

        $code = $validated[$field];
        $isValid = match (true) {
            $usesRecoveryCode => TwoFactor::useRecoveryCode($user, $code),
            TwoFactor::methodOf($user) === TwoFactorMethod::Email => TwoFactor::verifyEmailCode($request->session(), self::EMAIL_CODE_KEY, $code),
            default => TwoFactor::verifyAuthenticatorCode($user, $code),
        };

        if (! $isValid) {
            RateLimiter::hit($rateLimitKey);

            throw ValidationException::withMessages([$field => __('admin::auth.two_factor_invalid')])
                ->redirectTo($this->challengeUrl($usesRecoveryCode));
        }

        RateLimiter::clear($rateLimitKey);
        $request->session()->forget([self::SESSION_KEY, self::EMAIL_CODE_KEY]);

        $this->guard()->login($user);
        $request->session()->regenerate();

        return redirect()->to(LoginController::intendedUrl($request));
    }

    /**
     * Email a new code, at most once a minute.
     */
    public function resend(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null || TwoFactor::methodOf($user) !== TwoFactorMethod::Email) {
            return redirect()->route('admin.login');
        }

        $wasSent = RateLimiter::attempt(
            'admin-two-factor-resend|'.$user->getKey(),
            1,
            fn () => TwoFactor::sendEmailCode($user, $request->session(), self::EMAIL_CODE_KEY),
            60,
        );

        return redirect()->route('admin.two-factor.challenge')->with('status', __($wasSent ? 'admin::auth.two_factor_resent' : 'admin::auth.two_factor_resend_wait'));
    }

    /**
     * The admin who passed the password step, while the challenge has not expired and still applies.
     */
    private function pendingUser(Request $request): (Model&Authenticatable)|null
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || ! is_int($pending['expires_at'] ?? null) || $pending['expires_at'] < now()->getTimestamp()) {
            $request->session()->forget([self::SESSION_KEY, self::EMAIL_CODE_KEY]);

            return null;
        }

        $user = $this->guard()->getProvider()->retrieveById($pending['id'] ?? null);

        return $user instanceof Model && TwoFactor::isRequiredFor($user) ? $user : null;
    }

    private function challengeUrl(bool $usesRecoveryCode): string
    {
        return route('admin.two-factor.challenge', $usesRecoveryCode ? ['recovery' => 1] : []);
    }

    private function guard(): SessionGuard
    {
        $guard = Auth::guard(config('admin.guard'));

        abort_unless($guard instanceof SessionGuard, 500);

        return $guard;
    }
}
