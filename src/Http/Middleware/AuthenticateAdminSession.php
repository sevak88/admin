<?php

namespace WebtopUs\Admin\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * End an admin login whose password changed in another browser.
 *
 * Laravel's AuthenticateSession flushes the whole session on a mismatch, which
 * would also log the person out of the host application, so this one logs out
 * the admin guard only. The session keeps the hash the guard stores at login.
 */
class AuthenticateAdminSession implements AuthenticatesSessions
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard(config('admin.guard'));

        if (! $guard instanceof SessionGuard || ! $request->hasSession() || self::passwordHash($guard) === null) {
            return $next($request);
        }

        $sessionKey = self::sessionKey($guard);
        $storedHash = $request->session()->get($sessionKey);

        if (is_string($storedHash) && ! hash_equals($guard->hashPasswordForCookie(self::passwordHash($guard)), $storedHash)) {
            $guard->logoutCurrentDevice();
            $request->session()->forget($sessionKey);

            throw new AuthenticationException('Unauthenticated.', [$guard->name], route('admin.login'));
        }

        $response = $next($request);

        self::rememberPasswordHash($request, $guard);

        return $response;
    }

    /**
     * Store the current password's hash, so a password changed during this request keeps this login.
     */
    private static function rememberPasswordHash(Request $request, SessionGuard $guard): void
    {
        $passwordHash = self::passwordHash($guard);

        if ($passwordHash !== null && $request->hasSession()) {
            $request->session()->put(self::sessionKey($guard), $guard->hashPasswordForCookie($passwordHash));
        }
    }

    private static function sessionKey(SessionGuard $guard): string
    {
        return 'password_hash_'.$guard->name;
    }

    private static function passwordHash(SessionGuard $guard): ?string
    {
        $passwordHash = $guard->user()?->getAuthPassword();

        return is_string($passwordHash) && $passwordHash !== '' ? $passwordHash : null;
    }
}
