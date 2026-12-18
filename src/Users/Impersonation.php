<?php

namespace WebtopUs\Admin\Users;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LogicException;
use WebtopUs\Admin\Roles\Roles;

/**
 * Super admins logging in as another admin from the Admin users screen, and returning to their own account.
 *
 * Only while admin.impersonation and admin.roles are on. Turning it off hides the
 * action, but returning still works, so nobody is left in another admin's account. The session keeps who started it and a hash of their
 * password, so returning needs no password but fails closed when that admin was
 * deleted or changed their password meanwhile: the admin guard is then logged out.
 * Nobody can log in as someone else while already logged in as another admin.
 */
final class Impersonation
{
    public const string SESSION_KEY = 'admin_impersonator';

    /**
     * Whether admin.impersonation is on. It also needs roles, because only super admins may use it.
     */
    public static function isEnabled(): bool
    {
        return (bool) config('admin.impersonation.enabled') && Roles::isEnabled();
    }

    /**
     * Whether the user may log in as other admins at all: a super admin, with it on, not already logged in as someone else.
     */
    public static function canStart(?Authenticatable $user): bool
    {
        return $user !== null && self::isEnabled() && Roles::isSuperAdmin($user) && ! self::isActive();
    }

    /**
     * Whether the user may log in as this admin: never themselves, and never an admin the admin would refuse for an unverified email.
     */
    public static function canImpersonate(?Authenticatable $user, Model $record): bool
    {
        if (! self::canStart($user) || ! $record instanceof Authenticatable) {
            return false;
        }

        if ($user instanceof Model && $user->is($record)) {
            return false;
        }

        return ! config('admin.registration.email_verification') || ! $record instanceof MustVerifyEmail || $record->hasVerifiedEmail();
    }

    /**
     * Log the current admin in as another one, remembering who to return to.
     *
     * @throws LogicException When nobody is logged in on the admin guard.
     */
    public static function start(Request $request, Authenticatable $target): void
    {
        $guard = self::guard();
        $impersonator = $guard->user();

        if ($impersonator === null) {
            throw new LogicException('Logging in as another admin needs a logged in admin.');
        }

        $name = data_get($impersonator, 'name') ?: data_get($impersonator, 'email');

        $request->session()->put(self::SESSION_KEY, [
            'id' => $impersonator->getAuthIdentifier(),
            'name' => is_scalar($name) ? (string) $name : null,
            'password' => $guard->hashPasswordForCookie((string) $impersonator->getAuthPassword()),
        ]);

        $guard->login($target);
    }

    /**
     * Return to the admin who started it. False when that admin is gone or changed their password, and the admin guard was logged out instead.
     */
    public static function stop(Request $request): bool
    {
        $guard = self::guard();
        $stored = $request->session()->pull(self::SESSION_KEY);
        $impersonator = null;

        if (is_array($stored) && isset($stored['id'], $stored['password']) && is_string($stored['password'])) {
            $impersonator = $guard->getProvider()->retrieveById($stored['id']);

            if ($impersonator !== null && ! hash_equals($guard->hashPasswordForCookie((string) $impersonator->getAuthPassword()), $stored['password'])) {
                $impersonator = null;
            }
        }

        if ($impersonator === null) {
            $guard->logout();
            $request->session()->regenerateToken();

            return false;
        }

        $guard->login($impersonator);

        return true;
    }

    /**
     * Forget who started it, as logging out does.
     */
    public static function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * Whether the current admin was logged in by another one.
     */
    public static function isActive(): bool
    {
        return self::impersonator() !== null;
    }

    /**
     * Who started it, or null while the admin is logged in as themselves.
     *
     * @return array{id: int|string, name: string|null}|null
     */
    public static function impersonator(): ?array
    {
        $request = request();

        if (! $request->hasSession()) {
            return null;
        }

        $stored = $request->session()->get(self::SESSION_KEY);

        if (! is_array($stored) || ! isset($stored['id']) || (! is_int($stored['id']) && ! is_string($stored['id']))) {
            return null;
        }

        return ['id' => $stored['id'], 'name' => isset($stored['name']) && is_string($stored['name']) ? $stored['name'] : null];
    }

    private static function guard(): SessionGuard
    {
        $guard = Auth::guard(config('admin.guard'));

        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Logging in as another admin needs a session guard.');
        }

        return $guard;
    }
}
