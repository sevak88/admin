<?php

namespace WebtopUs\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeAdmin
{
    /**
     * Refuse users who may not open the admin.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize('viewAdmin');

        return $next($request);
    }
}
