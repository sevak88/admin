<?php

namespace WebtopUs\Admin\Support;

use WebtopUs\Admin\Navigation\NavigationGroup;

class FrontendConfig
{
    /**
     * Build `window.AdminConfig` for the admin application and the auth pages.
     *
     * The user name is passed in rather than read from the request, because
     * public auth routes do not switch to the admin guard and would show the
     * host's user. The same goes for whether the dashboard is shown, which
     * depends on the user's roles, and the log files screen, which is null when
     * it is off or the user may not open it.
     *
     * navigationGroups are the sidebar's groups in order. Groups with no resource the user may open are left out by the sidebar.
     *
     * impersonation is set while a super admin is logged in as this admin, with the super admin's name and this admin's email, which tells apart admins with one name.
     *
     * backups is the backups screen, which is null when it is off or the user may not open it.
     *
     * systemInfo is whether the user gets the system information button in the top bar.
     *
     * @param  array{delete: bool}|null  $logs
     * @param  array{impersonatorName: string|null, userEmail: string|null}|null  $impersonation
     * @param  array<int, NavigationGroup>  $navigationGroups
     * @param  array{create: bool, delete: bool}|null  $backups
     * @return array{
     *     appName: mixed,
     *     logoUrl: ?string,
     *     darkLogoUrl: ?string,
     *     accountEnabled: bool,
     *     dashboard: bool,
     *     logs: array{delete: bool}|null,
     *     backups: array{create: bool, delete: bool}|null,
     *     navigationGroups: array<int, array{key: string, label: string, icon: string, collapsed: bool}>,
     *     impersonation: array{impersonatorName: string|null, userEmail: string|null}|null,
     *     systemInfo: bool,
     *     basePath: string,
     *     apiBase: string,
     *     loginUrl: string,
     *     logoutUrl: string,
     *     localeUrl: string,
     *     locale: string,
     *     locales: mixed,
     *     contentLocales: array<string, string>,
     *     contentLocale: string,
     *     mainContentLocale: string,
     *     csrfToken: string,
     *     userName: ?string,
     *     translations: array<string, string>,
     *     editorUrls: array<string, ?string>,
     *     chartsUrl: ?string,
     *     mapsUrl: ?string,
     *     iconsUrl: ?string,
     * }
     */
    public static function make(?string $userName = null, bool $showsDashboard = true, ?array $logs = null, ?array $impersonation = null, array $navigationGroups = [], bool $showsSystemInfo = false, ?array $backups = null): array
    {
        $basePath = '/'.trim((string) config('admin.path'), '/');

        return [
            'appName' => config('app.name'),
            'logoUrl' => Brand::logoUrl(),
            'darkLogoUrl' => Brand::darkLogoUrl(),
            'accountEnabled' => (bool) config('admin.account.enabled'),
            'dashboard' => $showsDashboard,
            'logs' => $logs,
            'backups' => $backups,
            'navigationGroups' => array_map(fn (NavigationGroup $group): array => $group->toDefinition(), $navigationGroups),
            'impersonation' => $impersonation,
            'systemInfo' => $showsSystemInfo,
            'basePath' => $basePath,
            'apiBase' => rtrim($basePath, '/').'/api',
            'loginUrl' => route('admin.login'),
            'logoutUrl' => route('admin.logout'),
            'localeUrl' => route('admin.locale.update'),
            'locale' => app()->getLocale(),
            'locales' => config('admin.locales'),
            'contentLocales' => ContentLocales::all(),
            'contentLocale' => ContentLocales::current(),
            'mainContentLocale' => ContentLocales::main(),
            'csrfToken' => csrf_token(),
            'userName' => $userName,
            'translations' => Translations::forFrontend(),
            'editorUrls' => [
                'tiptap' => Assets::url('admin-editor.js'),
                'quill' => Assets::url('admin-editor-quill.js'),
                'suneditor' => Assets::url('admin-editor-suneditor.js'),
            ],
            'chartsUrl' => Assets::url('admin-charts.js'),
            'mapsUrl' => Assets::url('admin-maps.js'),
            'iconsUrl' => Assets::url('admin-icons.js'),
        ];
    }
}
