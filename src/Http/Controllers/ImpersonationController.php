<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Users\Impersonation;

class ImpersonationController
{
    /**
     * Return to the super admin who logged in as the current admin.
     *
     * The page reloads to `redirect` either way: the admin's home, or the login page
     * when that super admin is gone or changed their password, and nobody is logged in.
     */
    public function destroy(Request $request): JsonResponse
    {
        abort_unless(Impersonation::isActive(), 404);

        $returned = Impersonation::stop($request);

        return response()->json(['data' => [
            'redirect' => $returned ? route('admin.app') : route('admin.login'),
        ]]);
    }
}
