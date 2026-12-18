<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\Support\Turnstile;
use WebtopUs\Admin\TwoFactor\TwoFactor;
use WebtopUs\Admin\Users\Impersonation;

class LoginController
{
    private const MAX_FAILED_ATTEMPTS = 5;

    public function create(ViewFactory $views): View|RedirectResponse
    {
        if ($this->guard()->check()) {
            return redirect()->route('admin.app');
        }

        return $views->make('admin::login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $rateLimitKey = $this->rateLimitKey($request);

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_FAILED_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('admin::auth.throttle', ['seconds' => RateLimiter::availableIn($rateLimitKey)]),
            ]);
        }

        // After the limit, so a blocked attempt sends no request, and before the password, so a bot learns nothing about it.
        Turnstile::verify($request, 'login');

        $guard = $this->guard();
        $user = $guard->getProvider()->retrieveByCredentials($credentials);

        // An admin with a second step proves the password here, and is logged in by the challenge.
        if ($user instanceof Model && TwoFactor::isRequiredFor($user)) {
            if (! $guard->getProvider()->validateCredentials($user, $credentials)) {
                $this->failLogin($rateLimitKey);
            }

            RateLimiter::clear($rateLimitKey);

            if (config('hashing.rehash_on_login', true)) {
                $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
            }

            return TwoFactorChallengeController::begin($request, $user);
        }

        if (! $guard->attempt($credentials)) {
            $this->failLogin($rateLimitKey);
        }

        RateLimiter::clear($rateLimitKey);

        $request->session()->regenerate();

        return redirect()->to(self::intendedUrl($request));
    }

    /**
     * @throws ValidationException Always, after counting the failure.
     */
    private function failLogin(string $rateLimitKey): never
    {
        RateLimiter::hit($rateLimitKey);

        throw ValidationException::withMessages(['email' => __('admin::auth.failed')]);
    }

    /**
     * Log out of the admin only, leaving any host application login in place.
     *
     * Logged in as another admin, this ends that too, rather than returning to the super admin.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->guard()->logout();

        Impersonation::forget($request);

        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /**
     * Count failures per email and address, so one person cannot lock an account out everywhere.
     */
    private function rateLimitKey(Request $request): string
    {
        $email = Str::transliterate(Str::lower($request->string('email')->toString()));

        return "admin-login|{$email}|{$request->ip()}";
    }

    /**
     * Use the saved URL only when it is inside the admin, because the session is shared with the host.
     */
    public static function intendedUrl(Request $request): string
    {
        $homeUrl = route('admin.app');
        $intendedUrl = $request->session()->get('url.intended');

        if (! is_string($intendedUrl) || ($intendedUrl !== $homeUrl && ! str_starts_with($intendedUrl, $homeUrl.'/'))) {
            return $homeUrl;
        }

        $request->session()->forget('url.intended');

        return $intendedUrl;
    }

    private function guard(): SessionGuard
    {
        $guard = Auth::guard(config('admin.guard'));

        abort_unless($guard instanceof SessionGuard, 500);

        return $guard;
    }
}
