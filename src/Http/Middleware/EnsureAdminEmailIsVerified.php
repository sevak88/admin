<?php

namespace WebtopUs\Admin\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminEmailIsVerified
{
    /**
     * Keep unverified users out of the admin while verification is enabled.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            ! config('admin.registration.email_verification')
            || ! $user instanceof MustVerifyEmail
            || $user->hasVerifiedEmail()
        ) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, __('admin::auth.verify_required'));
        }

        return redirect()->route('admin.verification.notice');
    }
}
