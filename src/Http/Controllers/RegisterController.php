<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use WebtopUs\Admin\Support\Turnstile;

class RegisterController
{
    public function create(ViewFactory $views): View|RedirectResponse
    {
        $this->ensureRegistrationIsEnabled();

        if (Auth::guard(config('admin.guard'))->check()) {
            return redirect()->route('admin.app');
        }

        return $views->make('admin::register');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureRegistrationIsEnabled();

        // Before validation, whose unique rule tells which emails have an account.
        Turnstile::verify($request, 'register');

        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique((new $userModel)->getTable(), 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $userModel::query()->create([
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'password' => $attributes['password'],
        ]);

        /** @var Authenticatable $user */
        Auth::guard(config('admin.guard'))->login($user);

        $request->session()->regenerate();

        if (config('admin.registration.email_verification') && $user instanceof MustVerifyEmail) {
            $user->sendEmailVerificationNotification();

            return redirect()->route('admin.verification.notice');
        }

        return redirect()->route('admin.app');
    }

    /**
     * Checked at runtime, so the setting still works when routes are cached.
     */
    private function ensureRegistrationIsEnabled(): void
    {
        abort_unless(config('admin.registration.enabled'), 404);
    }
}
