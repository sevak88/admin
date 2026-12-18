<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\AdminServiceProvider;
use WebtopUs\Admin\Notifications\ResetAdminPassword;
use WebtopUs\Admin\Support\Turnstile;

class PasswordResetController
{
    /**
     * Show the form that asks for an email address.
     */
    public function create(ViewFactory $views): View|RedirectResponse
    {
        $this->ensurePasswordResetIsEnabled();

        if (Auth::guard(config('admin.guard'))->check()) {
            return redirect()->route('admin.app');
        }

        return $views->make('admin::forgot-password');
    }

    /**
     * Send a reset link.
     *
     * The response is the same whether or not the email belongs to an admin,
     * or a link was sent recently, so the form cannot reveal who has an account.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensurePasswordResetIsEnabled();

        Turnstile::verify($request, 'forgot-password');

        $credentials = $request->validate(['email' => ['required', 'string', 'email']]);

        $this->broker()->sendResetLink($credentials, function (CanResetPassword $user, string $token): void {
            if ($user instanceof Model) {
                $user->notify(new ResetAdminPassword($token));
            }
        });

        return back()->with('status', __('admin::auth.reset_link_sent'));
    }

    /**
     * Show the form that sets a new password, from the link in the email.
     */
    public function edit(Request $request, ViewFactory $views, string $token): View
    {
        $this->ensurePasswordResetIsEnabled();

        return $views->make('admin::reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    /**
     * Save the new password, then send the user to the login page.
     *
     * Following the emailed link proves the address, so an unverified account is verified too.
     */
    public function update(Request $request): RedirectResponse
    {
        $this->ensurePasswordResetIsEnabled();

        Turnstile::verify($request, 'reset-password');

        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = $this->broker()->reset($credentials, function (CanResetPassword $user, string $password): void {
            if (! $user instanceof Model || ! $user instanceof Authenticatable) {
                return;
            }

            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)]);

            if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            $user->save();

            event(new PasswordReset($user));
        });

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('admin::auth.reset_invalid')]);
        }

        return redirect()->route('admin.login')->with('status', __('admin::auth.reset_done'));
    }

    private function broker(): PasswordBroker
    {
        return Password::broker(AdminServiceProvider::PASSWORD_BROKER);
    }

    /**
     * Checked at runtime, so the setting still works when routes are cached.
     */
    private function ensurePasswordResetIsEnabled(): void
    {
        abort_unless(config('admin.password_reset.enabled'), 404);
    }
}
