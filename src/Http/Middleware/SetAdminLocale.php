<?php

namespace WebtopUs\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    public const SESSION_KEY = 'admin.locale';

    /**
     * Apply the chosen language to admin routes only, so the host application keeps its own.
     *
     * The choice is checked against the config on every request, so removing a
     * locale from the list stops it being used.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get(self::SESSION_KEY);

        if (is_string($locale) && array_key_exists($locale, config('admin.locales'))) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
