<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Support\PackageUpdates;
use WebtopUs\Admin\Support\SecurityAudit;
use WebtopUs\Admin\Support\SystemInfo;

class SystemInfoController
{
    /**
     * The system information menu. `checks_updates` and `checks_security` say whether to ask for those too. This server always has the security check, and another may not.
     */
    public function show(Request $request): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json([
            'data' => SystemInfo::describe(),
            'checks_updates' => PackageUpdates::isEnabled(),
            'checks_security' => true,
        ]);
    }

    /**
     * Newer releases of Laravel and this package. A request of its own, so a slow Packagist never delays the menu.
     */
    public function updates(Request $request): JsonResponse
    {
        $this->authorizeView($request);
        abort_unless(PackageUpdates::isEnabled(), 404);

        return response()->json(['data' => PackageUpdates::describe()]);
    }

    /**
     * Known vulnerabilities in the installed Composer packages.
     */
    public function security(Request $request): JsonResponse
    {
        $this->authorizeView($request);

        return response()->json(['data' => SecurityAudit::report()]);
    }

    /**
     * Answer 404 while it is off, so the routes stay cacheable, and 403 while roles are on for anyone but a super admin.
     */
    private function authorizeView(Request $request): void
    {
        abort_unless(SystemInfo::isEnabled(), 404);
        abort_unless(SystemInfo::isVisibleTo($request->user()), 403);
    }
}
