<?php

use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Roles\AdminRoleResource;
use WebtopUs\Admin\Users\AdminUserResource;

return [

    /*
    |--------------------------------------------------------------------------
    | Admin Path
    |--------------------------------------------------------------------------
    |
    | The URI prefix for every admin route, including the API. The admin is
    | served from this path, and its API from this path followed by /api.
    |
    */

    'path' => env('ADMIN_PATH', 'admin'),

    /*
    |--------------------------------------------------------------------------
    | Admin Domain
    |--------------------------------------------------------------------------
    |
    | The domain where the admin is available. Leave this null to serve it
    | from the host application's main domain.
    |
    */

    'domain' => env('ADMIN_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Admin Middleware
    |--------------------------------------------------------------------------
    |
    | The middleware applied to every admin route. The package adds its own
    | authentication and viewAdmin gate checks after these.
    |
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Admin Guard
    |--------------------------------------------------------------------------
    |
    | The authentication guard for the admin. The package registers it, with
    | the user model below, so admin logins stay separate from the host
    | application's users. A guard with this name in config/auth.php is
    | used as it stands.
    |
    */

    'guard' => 'admin',

    /*
    |--------------------------------------------------------------------------
    | Admin User Model
    |--------------------------------------------------------------------------
    |
    | The model that logs in to the admin. If you change it, also define the
    | viewAdmin gate, because the default gate only accepts AdminUser.
    |
    */

    'user_model' => AdminUser::class,

    /*
    |--------------------------------------------------------------------------
    | Admin Brand
    |--------------------------------------------------------------------------
    |
    | Logo images for the sidebar and the auth pages, in place of the
    | admin's own logo. Each value is a full URL or a path inside the
    | public folder, such as images/logo.svg. logo shows in the
    | light theme and logo_dark in the dark theme. When only one is set, it
    | is used for both. The sidebar is dark navy in both themes, so it shows
    | logo_dark.
    |
    | color sets the accent of buttons, links and the first chart colour,
    | as a hex value such as #0f766e, and color_dark the same for the dark
    | theme. When only one is set, the other theme gets a lighter or darker
    | shade of it. Each is adjusted just enough to keep text readable.
    |
    */

    'brand' => [
        'logo' => env('ADMIN_LOGO'),
        'logo_dark' => env('ADMIN_LOGO_DARK'),
        'color' => env('ADMIN_BRAND_COLOR'),
        'color_dark' => env('ADMIN_BRAND_COLOR_DARK'),
        'favicon' => env('ADMIN_FAVICON'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Locales
    |--------------------------------------------------------------------------
    |
    | The languages people can choose, as locale => name. The language
    | selector appears when more than one is listed. A choice only affects
    | the admin, and falls back to the application's locale when none is set.
    | Translate a locale in lang/vendor/admin/{locale}.
    |
    */

    'locales' => [
        'en' => 'English',
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Locales
    |--------------------------------------------------------------------------
    |
    | The languages records are written in, as locale => name, for fields
    | marked translatable(). These are separate from the interface languages
    | above. The first one is the main language: a required field must be
    | filled in it, and it is shown wherever another language is empty.
    |
    */

    'content_locales' => [
        'en' => 'English',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Resources
    |--------------------------------------------------------------------------
    |
    | Resource classes in this directory are registered automatically, and
    | admin:resource creates new ones here. Set the path to null to list
    | every resource yourself with Admin::resources().
    |
    */

    'resources' => [
        'path' => app_path('Admin'),
        'namespace' => 'App\\Admin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Pagination
    |--------------------------------------------------------------------------
    |
    | How many records a list shows per page, and the page sizes people can
    | choose below it. A resource can change both with perPage() and
    | perPageOptions(). The default size is always one of the choices.
    |
    */

    'pagination' => [
        'per_page' => 25,
        'per_page_options' => [10, 25, 50, 100],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Exports
    |--------------------------------------------------------------------------
    |
    | The most rows a list export of all matching records may have. Larger
    | exports are refused, and people narrow the list first. A resource can
    | change it with Export::maxRows().
    |
    */

    'export' => [
        'max_rows' => 10000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Audit Log
    |--------------------------------------------------------------------------
    |
    | Resources with audit() record the changes admins make. Entries older
    | than this many days are removed by `php artisan model:prune --model=
    | "WebtopUs\Admin\Models\AdminAuditLog"`. Null keeps them for ever.
    |
    */

    'audit' => [
        'keep_days' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Uploads
    |--------------------------------------------------------------------------
    |
    | File fields upload to this folder first, on the field's own disk, and
    | move the file into place when the form is saved. Uploads that are
    | never saved stay here, so clear out files older than a day.
    |
    */

    'uploads' => [
        'temporary_directory' => 'admin-tmp',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Rich Text
    |--------------------------------------------------------------------------
    |
    | The editor RichText fields use, unless a field picks one with editor().
    | Built in are tiptap, quill and suneditor. A plugin can register more
    | in the browser with window.Admin.editor(), under its own name.
    |
    */

    'rich_text' => [
        'editor' => env('ADMIN_RICH_TEXT_EDITOR', 'tiptap'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Maps
    |--------------------------------------------------------------------------
    |
    | Address and Location fields draw maps and search places through one of
    | these providers, the default one unless a field calls provider(). A
    | provider names the browser's map and the server's geocoder.
    |
    | osm draws OpenStreetMap tiles with Leaflet and searches with Photon,
    | which needs no key. Set its geocoder to nominatim for OpenStreetMap's
    | own search, with a Search button, or point url at your own server.
    |
    | google uses Google Maps and the Places API (New). The key stays on the
    | server, and the browser key, restricted to your admin's address, draws
    | the map. A map ID turns on Google's advanced markers.
    |
    */

    'maps' => [
        'provider' => env('ADMIN_MAP_PROVIDER', 'osm'),
        'center' => [20, 0],
        'zoom' => 2,
        'providers' => [
            'osm' => [
                'map' => 'leaflet',
                'tiles' => env('ADMIN_MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                'max_zoom' => 19,
                'geocoder' => 'photon',
                'url' => null,
            ],
            'google' => [
                'map' => 'google',
                'geocoder' => 'google',
                'key' => env('ADMIN_GOOGLE_MAPS_KEY'),
                'browser_key' => env('ADMIN_GOOGLE_MAPS_BROWSER_KEY', env('ADMIN_GOOGLE_MAPS_KEY')),
                'map_id' => env('ADMIN_GOOGLE_MAPS_MAP_ID'),
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Registration
    |--------------------------------------------------------------------------
    |
    | When registration is enabled, anyone can create an account at the
    | /register path. New accounts pass the default viewAdmin gate, so limit
    | access with your own gate and policies before you enable it.
    |
    | With email verification enabled, unverified users cannot open the admin
    | until they follow the link sent to them. This applies to every user,
    | including accounts created before it was enabled.
    |
    */

    'registration' => [
        'enabled' => (bool) env('ADMIN_REGISTRATION', false),
        'email_verification' => (bool) env('ADMIN_EMAIL_VERIFICATION', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Password reset
    |--------------------------------------------------------------------------
    |
    | Admin users can ask for a reset link by email from the login page. It
    | needs a working mail setup. Links stop working after `expire` minutes.
    |
    */

    'password_reset' => [
        'enabled' => (bool) env('ADMIN_PASSWORD_RESET', true),
        'expire' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile
    |--------------------------------------------------------------------------
    |
    | Checks that a person, not a bot, sends the auth forms. It is on while
    | both keys are set. Create them in the Cloudflare dashboard, for the
    | domain the admin runs on. While Cloudflare cannot be reached, these
    | forms are refused, so remove a key to turn the check off.
    |
    | The pages are login, register, forgot-password and reset-password.
    |
    */

    'turnstile' => [
        'site_key' => env('ADMIN_TURNSTILE_SITE_KEY'),
        'secret_key' => env('ADMIN_TURNSTILE_SECRET_KEY'),
        'pages' => ['login', 'register', 'forgot-password', 'reset-password'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Account
    |--------------------------------------------------------------------------
    |
    | The account page, opened from the user's name in the top bar, where
    | people change their own name, email and password, and log out their
    | other browsers. With deletion on, they can also delete their own
    | account, unless it is the only one left.
    |
    */

    'account' => [
        'enabled' => (bool) env('ADMIN_ACCOUNT', true),
        'deletion' => (bool) env('ADMIN_ACCOUNT_DELETION', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Two-factor authentication
    |--------------------------------------------------------------------------
    |
    | When enabled, people can turn on a second login step from their account
    | page. The method sets how they get the code: "authenticator" for an app
    | such as Google Authenticator, or "email" for a code sent to their email
    | address. Each person also gets one-time recovery codes.
    |
    | People who turned it on keep their method if you change it here. Turning
    | it off here skips the second step for everyone, and keeps their setup.
    |
    */

    'two_factor' => [
        'enabled' => (bool) env('ADMIN_TWO_FACTOR', false),
        'method' => env('ADMIN_TWO_FACTOR_METHOD', 'authenticator'),
        'email_code_expire' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin users
    |--------------------------------------------------------------------------
    |
    | When enabled, an Admin users screen lets admins create, edit and delete
    | other admins. Turning roles on below also turns it on, because roles
    | are given there. While roles are off, every admin may use it, unless you
    | define a policy for the user model or the manageAdminUsers gate. While
    | roles are on, the admin-users permissions decide, and admins can also
    | choose each other's roles there.
    |
    | The resource is the screen's class. Replace it with your own class
    | extending it.
    |
    */

    'users' => [
        'enabled' => (bool) env('ADMIN_USERS', false),
        'resource' => AdminUserResource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles and permissions
    |--------------------------------------------------------------------------
    |
    | When enabled, an admin can only do what their roles allow, such as
    | viewing or editing one resource's records. A super admin role allows
    | everything. Model policies still apply on top of roles, and a model
    | without a policy is allowed by its role alone.
    |
    | Run "php artisan admin:roles" before turning it on, so the current
    | admins get the super admin role and nobody is locked out.
    |
    | The resource is the Roles screen's class, shown while it is on. Replace
    | it with your own class extending it. The Admin users screen above is
    | always on with roles, so admins can be given their roles.
    |
    | With dashboard_permission on, the dashboard is only shown to admins
    | whose roles grant View the dashboard. Others open their first screen.
    |
    */

    'roles' => [
        'enabled' => (bool) env('ADMIN_ROLES', false),
        'resource' => AdminRoleResource::class,
        'dashboard_permission' => (bool) env('ADMIN_DASHBOARD_PERMISSION', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Log in as another admin
    |--------------------------------------------------------------------------
    |
    | When enabled, super admins can log in as any other admin from the Admin
    | users screen, to see the admin exactly as that admin does, and return
    | to their own account from a bar at the top. It needs roles above, since
    | only super admins may use it. Changes made meanwhile are recorded in the
    | history with the super admin's name. Turning it off only hides the
    | button: an admin already logged in as someone else can still return.
    |
    */

    'impersonation' => [
        'enabled' => (bool) env('ADMIN_IMPERSONATION', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Log files
    |--------------------------------------------------------------------------
    |
    | When enabled, a Logs screen in the sidebar lists the *.log files in the
    | directory, shows their entries newest first, and downloads or deletes
    | a file. Logs can hold stack traces, queries and secrets, so it is off
    | by default.
    |
    | While roles are off, every admin may view and delete logs, unless you
    | define the viewAdminLogs and deleteAdminLogs gates. While roles are on,
    | the View log files and Delete log files permissions also decide.
    |
    | per_page is how many entries load at a time.
    |
    */

    'logs' => [
        'enabled' => (bool) env('ADMIN_LOGS', false),
        'directory' => storage_path('logs'),
        'per_page' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | When enabled, a Backups screen in the sidebar lists the backups that
    | spatie/laravel-backup keeps on its disks, starts a new one, and
    | downloads or deletes one. It needs that package installed: which
    | databases, files and disks a backup holds is set in its own
    | config/backup.php. A backup holds the whole database, password hashes
    | included, so it is off by default.
    |
    | New backups run on the queue, on this connection and queue, or the
    | default ones when null. Without a queue worker, use the sync
    | connection, and the backup runs while the admin waits.
    |
    | While roles are off, every admin may view, start and delete backups,
    | unless you define the viewAdminBackups, createAdminBackups and
    | deleteAdminBackups gates. While roles are on, the View backups, Create
    | backups and Delete backups permissions also decide.
    |
    */

    'backups' => [
        'enabled' => (bool) env('ADMIN_BACKUPS', false),
        'connection' => env('ADMIN_BACKUPS_CONNECTION'),
        'queue' => env('ADMIN_BACKUPS_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | System information
    |--------------------------------------------------------------------------
    |
    | A button in the top bar that shows the environment, the Laravel, PHP and
    | package versions, the drivers in use and the server's limits. It never
    | shows credentials, host names or file paths.
    |
    | While roles are off, every admin may open it. While roles are on, only
    | super admins may.
    |
    | It also lists known vulnerabilities in your Composer packages, like
    | "composer audit". Opening it sends Packagist the names of your packages
    | that came from there, at most twice a day, and never those of private
    | packages. With check_updates on, it also asks Packagist for newer
    | releases of Laravel and this package.
    |
    */

    'system_info' => [
        'enabled' => (bool) env('ADMIN_SYSTEM_INFO', true),
        'check_updates' => (bool) env('ADMIN_SYSTEM_INFO_UPDATES', true),
    ],

];
