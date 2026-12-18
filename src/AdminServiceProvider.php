<?php

namespace WebtopUs\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use WebtopUs\Admin\Backups\Backups;
use WebtopUs\Admin\Console\AiCommand;
use WebtopUs\Admin\Console\DoctorCommand;
use WebtopUs\Admin\Console\InspectCommand;
use WebtopUs\Admin\Console\InstallCommand;
use WebtopUs\Admin\Console\MakeFieldCommand;
use WebtopUs\Admin\Console\MakeResourceCommand;
use WebtopUs\Admin\Console\MakeUserCommand;
use WebtopUs\Admin\Console\MakeViewCommand;
use WebtopUs\Admin\Console\PublishCommand;
use WebtopUs\Admin\Console\ResetTwoFactorCommand;
use WebtopUs\Admin\Console\RolesCommand;
use WebtopUs\Admin\Http\Middleware\AuthenticateAdmin;
use WebtopUs\Admin\Http\Middleware\AuthenticateAdminSession;
use WebtopUs\Admin\Http\Middleware\AuthorizeAdmin;
use WebtopUs\Admin\Http\Middleware\EnsureAdminEmailIsVerified;
use WebtopUs\Admin\Http\Middleware\SetAdminLocale;
use WebtopUs\Admin\Logs\LogFiles;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Support\Trash;

class AdminServiceProvider extends ServiceProvider
{
    /**
     * Settings whose value is a whole map, so a host's map replaces the default
     * rather than gaining its entries.
     *
     * @var list<string>
     */
    private const array REPLACED_MAPS = ['locales', 'content_locales'];

    /** The password broker the admin's reset pages use. */
    public const string PASSWORD_BROKER = 'admin_users';

    /**
     * Register the package's configuration.
     */
    public function register(): void
    {
        $this->mergeConfigRecursively(__DIR__.'/../config/admin.php', 'admin');

        $this->registerGuard();
        $this->registerPasswordBroker();

        $this->app->singleton(Admin::class);
    }

    /**
     * Merges the package defaults under the host's settings at every depth, so a
     * published config/admin.php from an older version still gets defaults for
     * keys added later inside groups such as `registration`. Laravel's
     * mergeConfigFrom() only merges the top level.
     */
    private function mergeConfigRecursively(string $path, string $key): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');

        /** @var array<string, mixed> $defaults */
        $defaults = require $path;

        /** @var array<string, mixed> $settings */
        $settings = $config->get($key, []);

        $config->set($key, $this->mergeSettings($defaults, $settings));
    }

    /**
     * @param  array<array-key, mixed>  $defaults
     * @param  array<array-key, mixed>  $settings
     * @return array<array-key, mixed>
     */
    private function mergeSettings(array $defaults, array $settings): array
    {
        foreach ($settings as $name => $value) {
            $default = $defaults[$name] ?? null;

            $defaults[$name] = is_array($default) && is_array($value) && ! array_is_list($default) && ! in_array($name, self::REPLACED_MAPS, true)
                ? $this->mergeSettings($default, $value)
                : $value;
        }

        return $defaults;
    }

    /**
     * Bootstrap the package's routes, gate, and publishable files.
     */
    public function boot(): void
    {
        $this->defineGate();
        $this->defineRouteBindings();
        $this->defineRoutes();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'admin');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'admin');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([AiCommand::class, DoctorCommand::class, InspectCommand::class, InstallCommand::class, MakeFieldCommand::class, MakeResourceCommand::class, MakeUserCommand::class, MakeViewCommand::class, PublishCommand::class, ResetTwoFactorCommand::class, RolesCommand::class]);

            $this->publishes([
                __DIR__.'/../config/admin.php' => config_path('admin.php'),
            ], 'admin-config');

            $this->publishes([
                __DIR__.'/../dist' => public_path('vendor/admin'),
            ], 'admin-assets');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/admin'),
            ], 'admin-views');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/admin'),
            ], 'admin-lang');

            // Filenames stay unchanged, so Laravel treats a published copy as the same migration.
            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'admin-migrations');
        }
    }

    /**
     * Accept admin users by default, so a swapped user model must define its own gates.
     *
     * manageAdminFiles allows creating folders, and moving, copying and deleting files in a file manager.
     * While admin.roles is on, it also needs the files.manage permission.
     *
     * viewAdminLogs opens the log files screen and downloads files, and deleteAdminLogs deletes them.
     *
     * viewAdminBackups opens the backups screen and downloads backups, createAdminBackups starts one, and deleteAdminBackups deletes them.
     *
     * manageAdminUsers allows the Admin users screen while admin.roles is off and the user model has no policy.
     */
    private function defineGate(): void
    {
        if (! Gate::has('viewAdmin')) {
            Gate::define('viewAdmin', fn (mixed $user): bool => $user instanceof AdminUser);
        }

        if (! Gate::has('manageAdminUsers')) {
            Gate::define('manageAdminUsers', fn (mixed $user): bool => $user instanceof AdminUser);
        }

        if (! Gate::has('manageAdminFiles')) {
            Gate::define('manageAdminFiles', fn (mixed $user): bool => $user instanceof AdminUser);
        }

        if (! Gate::has(LogFiles::VIEW_GATE)) {
            Gate::define(LogFiles::VIEW_GATE, fn (mixed $user): bool => $user instanceof AdminUser);
        }

        if (! Gate::has(LogFiles::DELETE_GATE)) {
            Gate::define(LogFiles::DELETE_GATE, fn (mixed $user): bool => $user instanceof AdminUser);
        }

        foreach ([Backups::VIEW_GATE, Backups::CREATE_GATE, Backups::DELETE_GATE] as $gate) {
            if (! Gate::has($gate)) {
                Gate::define($gate, fn (mixed $user): bool => $user instanceof AdminUser);
            }
        }

        // While roles are on, these gates also need their permission, even when the host defined the gate.
        Gate::before(function (mixed $user, string $ability): ?bool {
            $permission = [
                'manageAdminFiles' => Roles::MANAGE_FILES,
                LogFiles::VIEW_GATE => Roles::VIEW_LOGS,
                LogFiles::DELETE_GATE => Roles::DELETE_LOGS,
                Backups::VIEW_GATE => Roles::VIEW_BACKUPS,
                Backups::CREATE_GATE => Roles::CREATE_BACKUPS,
                Backups::DELETE_GATE => Roles::DELETE_BACKUPS,
            ][$ability] ?? null;

            return $permission !== null && Roles::isEnabled() && ! Roles::grants($user, $permission) ? false : null;
        });
    }

    /**
     * Register the admin guard unless the host application already defines it.
     */
    private function registerGuard(): void
    {
        $guard = config('admin.guard');

        if (config()->has("auth.guards.{$guard}")) {
            return;
        }

        config()->set("auth.guards.{$guard}", ['driver' => 'session', 'provider' => 'admin_users']);
        config()->set('auth.providers.admin_users', ['driver' => 'eloquent', 'model' => config('admin.user_model')]);
    }

    /**
     * Register the admin's password broker unless the host application already defines it.
     *
     * Tokens go in their own table, so a host user with the same email never replaces an admin's link.
     */
    private function registerPasswordBroker(): void
    {
        if (config()->has('auth.passwords.'.self::PASSWORD_BROKER)) {
            return;
        }

        config()->set('auth.passwords.'.self::PASSWORD_BROKER, [
            'provider' => config('auth.guards.'.config('admin.guard').'.provider', 'admin_users'),
            'table' => 'admin_password_reset_tokens',
            'expire' => (int) config('admin.password_reset.expire', 60),
            'throttle' => 60,
        ]);
    }

    private function defineRouteBindings(): void
    {
        Route::bind('adminResource', function (string $uriKey): Resource {
            return $this->app->make(Admin::class)->findResource($uriKey) ?? abort(404);
        });

        Route::bind('adminRecord', function (string $key, RouteDefinition $route): Model {
            /** @var AdminResource $resource */
            $resource = $route->parameter('adminResource');

            $query = $resource->query();

            // Routes marked withTrashed() also find soft deleted records, such as the detail page and restore.
            if ($route->allowsTrashedBindings() && $resource->showsTrashedRecords()) {
                Trash::withTrashed($query);
            }

            return $query
                ->where($resource::newModel()->getRouteKeyName(), $key)
                ->firstOrFail();
        });
    }

    private function defineRoutes(): void
    {
        /** @var array<int, string> $middleware */
        $middleware = [...config('admin.middleware'), SetAdminLocale::class];
        $protectedMiddleware = [...$middleware, AuthenticateAdmin::class, AuthenticateAdminSession::class, EnsureAdminEmailIsVerified::class, AuthorizeAdmin::class];

        Route::group([
            'domain' => config('admin.domain'),
            'prefix' => config('admin.path'),
            'as' => 'admin.',
            'middleware' => $middleware,
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/auth.php');
        });

        Route::group([
            'domain' => config('admin.domain'),
            'prefix' => config('admin.path').'/api',
            'as' => 'admin.api.',
            'middleware' => $protectedMiddleware,
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        });

        Route::group([
            'domain' => config('admin.domain'),
            'prefix' => config('admin.path'),
            'as' => 'admin.',
            'middleware' => $protectedMiddleware,
        ], function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });
    }
}
