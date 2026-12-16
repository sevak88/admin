<?php

namespace Sevak88\Admin\Http\Controllers;

use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Sevak88\Admin\Admin;
use Sevak88\Admin\Backups\Backups;
use Sevak88\Admin\Logs\LogFiles;
use Sevak88\Admin\Support\Assets;
use Sevak88\Admin\Support\FrontendConfig;
use Sevak88\Admin\Support\SystemInfo;
use Sevak88\Admin\Users\Impersonation;

class AppController
{
    /**
     * Serve the single-page application for every admin URL.
     *
     * The page says whether the user may open the dashboard, so the sidebar can leave it out
     * and the home page can open the first resource instead. The same goes for the log files screen
     * and the system information button.
     * While a super admin is logged in as this admin, the page names them, for the way back.
     * The sidebar's groups come with the page, with names in the admin's language.
     */
    public function __invoke(Request $request, ViewFactory $views, Admin $admin): View
    {
        $user = $request->user();
        $userName = $user?->getAttribute('name');
        $showsDashboard = $user === null || $admin->currentDashboard()->isVisibleTo($user);
        $impersonator = $user === null ? null : Impersonation::impersonator();
        $userEmail = $user?->getAttribute('email');

        return $views->make('admin::app', [
            'assetVersion' => Assets::version(),
            'pluginScripts' => $admin->scriptUrls(),
            'pluginStyles' => $admin->styleUrls(),
            'title' => config('app.name'),
            'config' => FrontendConfig::make(
                is_string($userName) ? $userName : null,
                $showsDashboard,
                $user === null ? null : LogFiles::abilitiesFor($user),
                $impersonator === null ? null : [
                    'impersonatorName' => $impersonator['name'],
                    'userEmail' => is_string($userEmail) ? $userEmail : null,
                ],
                $user === null ? [] : $admin->sidebarNavigationGroups(),
                SystemInfo::isVisibleTo($user),
                $user === null ? null : Backups::abilitiesFor($user),
            ),
        ]);
    }
}
