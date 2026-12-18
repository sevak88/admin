<?php

namespace WebtopUs\Admin\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAdmin extends Authenticate
{
    /**
     * Authenticate against the admin guard and make it the guard for this request.
     *
     * Setting the default means request users, gates, and policies all see the
     * admin user rather than the host application's user.
     *
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     */
    public function handle($request, Closure $next, ...$guards): Response
    {
        $guard = config('admin.guard');

        Auth::shouldUse($guard);

        return parent::handle($request, $next, $guard);
    }

    protected function redirectTo(Request $request): string
    {
        return route('admin.login');
    }
}
