<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\Roles\Roles;

/**
 * The logged-in admin's own account: profile, password, other browsers and deletion.
 *
 * Every change that could lock the person out, or that a stolen session could
 * abuse, asks for the current password first.
 */
class AccountController
{
    public function show(Request $request): JsonResponse
    {
        $this->ensureAccountIsEnabled();

        return response()->json(['data' => $this->account($this->user($request))]);
    }

    /**
     * Save the name and email. A new email needs the current password, and is verified again while verification is on.
     */
    public function update(Request $request): JsonResponse
    {
        $this->ensureAccountIsEnabled();

        $user = $this->user($request);
        $emailChanged = $request->input('email') !== $user->getAttribute('email');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($user->getTable(), 'email')->ignore($user->getKey(), $user->getKeyName())],
            'current_password' => [Rule::requiredIf($emailChanged), 'nullable', 'string', 'current_password:'.config('admin.guard')],
        ], attributes: $this->attributeNames());

        $user->forceFill(['name' => $validated['name'], 'email' => $validated['email']]);

        $needsVerification = $emailChanged && config('admin.registration.email_verification') && $user instanceof MustVerifyEmail;

        if ($needsVerification) {
            $user->forceFill(['email_verified_at' => null]);
        }

        $user->save();

        if ($needsVerification) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'data' => $this->account($user),
            'message' => __('admin::ui.account_saved'),
            'redirect' => $needsVerification ? route('admin.verification.notice') : null,
        ]);
    }

    /**
     * Change the password. Other browsers are logged out, and this one stays logged in.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $this->ensureAccountIsEnabled();

        $user = $this->user($request);

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.config('admin.guard')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], attributes: $this->attributeNames());

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        return response()->json(['message' => __('admin::ui.account_password_saved')]);
    }

    /**
     * End this admin's logins in every other browser, by rehashing the same password.
     */
    public function logoutOtherBrowsers(Request $request): JsonResponse
    {
        $this->ensureAccountIsEnabled();

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.config('admin.guard')],
        ], attributes: $this->attributeNames());

        $this->guard()->logoutOtherDevices($validated['current_password']);

        return response()->json(['message' => __('admin::ui.account_other_browsers_done')]);
    }

    /**
     * Delete the account and log out of the admin only, leaving any host login in place.
     */
    public function destroy(Request $request): JsonResponse
    {
        $this->ensureAccountIsEnabled();
        abort_unless(config('admin.account.deletion'), 404);

        $user = $this->user($request);

        $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.config('admin.guard')],
        ], attributes: $this->attributeNames());

        if ($this->isLastAccount($user)) {
            throw ValidationException::withMessages(['current_password' => __('admin::ui.account_delete_last')]);
        }

        if ($this->isLastSuperAdmin($user)) {
            throw ValidationException::withMessages(['current_password' => __('admin::ui.account_delete_last_super')]);
        }

        $this->guard()->logout();
        $user->delete();

        $request->session()->forget('password_hash_'.config('admin.guard'));
        $request->session()->regenerateToken();

        return response()->json(['redirect' => route('admin.login')]);
    }

    /**
     * @return array{name: mixed, email: mixed, email_verification: bool, can_delete: bool, two_factor: array{available: bool, method: string|null, enabled: bool, enabled_method: string|null, recovery_codes_left: int}}
     */
    private function account(Model $user): array
    {
        return [
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'email_verification' => config('admin.registration.email_verification') && $user instanceof MustVerifyEmail,
            'can_delete' => config('admin.account.deletion') && ! $this->isLastAccount($user) && ! $this->isLastSuperAdmin($user),
            'two_factor' => AccountTwoFactorController::state($user),
        ];
    }

    /**
     * Name each input as the account page labels it, so validation messages follow the admin's language.
     *
     * @return array<string, string>
     */
    private function attributeNames(): array
    {
        return [
            'name' => (string) __('admin::ui.account_name'),
            'email' => (string) __('admin::ui.account_email'),
            'current_password' => (string) __('admin::ui.account_current_password'),
            'password' => (string) __('admin::ui.account_new_password'),
        ];
    }

    /**
     * Deleting the only account would leave nobody able to log in.
     */
    private function isLastAccount(Model $user): bool
    {
        return ! $user->newQuery()->whereKeyNot($user->getKey())->exists();
    }

    /**
     * Whether deleting the account would leave no super admin while roles are on.
     */
    private function isLastSuperAdmin(Model $user): bool
    {
        return Roles::isEnabled() && Roles::isSuperAdmin($user) && ! Roles::hasOtherSuperAdmin($user);
    }

    private function user(Request $request): Model
    {
        $user = $request->user();

        abort_unless($user instanceof Model, 404);

        return $user;
    }

    private function guard(): SessionGuard
    {
        $guard = Auth::guard(config('admin.guard'));

        abort_unless($guard instanceof SessionGuard, 404);

        return $guard;
    }

    /**
     * Checked at runtime, so the setting still works when routes are cached.
     */
    private function ensureAccountIsEnabled(): void
    {
        abort_unless(config('admin.account.enabled'), 404);
    }
}
