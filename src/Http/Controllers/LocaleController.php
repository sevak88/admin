<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Http\Middleware\SetAdminLocale;

class LocaleController
{
    /**
     * Remember the chosen language, and return to the same page.
     *
     * It is public so guests can switch language on the login page.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('admin.locales')))],
        ]);

        $request->session()->put(SetAdminLocale::SESSION_KEY, $validated['locale']);

        return back(fallback: route('admin.app'));
    }
}
