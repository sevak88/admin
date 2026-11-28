<?php

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Reflector;
use Illuminate\Support\ServiceProvider;
use Sevak88\Admin\AdminServiceProvider;
use Sevak88\Admin\Models\AdminUser;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\artisan;

test('it registers the service provider', function () {
    expect(app()->getProvider(AdminServiceProvider::class))->toBeInstanceOf(AdminServiceProvider::class);
});

test('it merges the default configuration', function () {
    expect(config('admin.path'))->toBe('admin-app')
        ->and(config('admin.domain'))->toBeNull()
        ->and(config('admin.middleware'))->toBe(['web']);
});

test('it keeps configuration set by the host application', function () {
    config()->set('admin.path', 'backoffice');

    (new AdminServiceProvider(app()))->register();

    expect(config('admin.path'))->toBe('backoffice');
});

it('fills in nested defaults missing from an older published configuration', function () {
    config()->set('admin', [
        'path' => 'backoffice',
        'resources' => ['path' => null],
        'registration' => ['enabled' => true],
    ]);

    (new AdminServiceProvider(app()))->register();

    expect(config('admin.path'))->toBe('backoffice')
        ->and(config('admin.resources.path'))->toBeNull()
        ->and(config('admin.resources.namespace'))->toBe('App\\Admin')
        ->and(config('admin.registration.enabled'))->toBeTrue()
        ->and(config('admin.registration.email_verification'))->toBeTrue()
        ->and(config('admin.guard'))->toBe('admin');
});

it('replaces list and map settings with the host value instead of merging them', function () {
    config()->set('admin', [
        'middleware' => ['api'],
        'locales' => ['ru' => 'Русский'],
    ]);

    (new AdminServiceProvider(app()))->register();

    expect(config('admin.middleware'))->toBe(['api'])
        ->and(config('admin.locales'))->toBe(['ru' => 'Русский']);
});

test('it publishes the configuration under the admin-config tag', function () {
    $publishedPaths = ServiceProvider::pathsToPublish(AdminServiceProvider::class, 'admin-config');

    expect($publishedPaths)->toHaveCount(1)
        ->and(array_values($publishedPaths))->toBe([config_path('admin.php')]);
});

test('it serves the admin from a path set in the published configuration', function () {
    config()->set('admin.path', 'backoffice');

    Route::setRoutes(new RouteCollection);
    (new AdminServiceProvider(app()))->boot();
    Route::getRoutes()->refreshNameLookups();

    expect(route('admin.api.resources.index', absolute: false))->toBe('/backoffice/api/resources')
        ->and(route('admin.app', absolute: false))->toBe('/backoffice');
});

test('it registers an isolated guard for admin users', function () {
    expect(config('auth.guards.admin'))->toBe(['driver' => 'session', 'provider' => 'admin_users'])
        ->and(config('auth.providers.admin_users.model'))->toBe(AdminUser::class)
        ->and(config('auth.defaults.guard'))->toBe('web');
});

test('it keeps a guard defined by the host application', function () {
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    (new AdminServiceProvider(app()))->register();

    expect(config('auth.guards.admin.provider'))->toBe('users');
});

test('it publishes the migrations under the admin-migrations tag', function () {
    $publishedPaths = ServiceProvider::pathsToPublish(AdminServiceProvider::class, 'admin-migrations');

    expect(array_values($publishedPaths))->toBe([database_path('migrations')]);
});

test('it runs each migration once when a published copy also exists', function () {
    artisan('vendor:publish', ['--tag' => 'admin-migrations']);

    $migrationNames = array_keys(app('migrator')->getMigrationFiles(app('migrator')->paths()));
    $publishedFiles = File::glob(database_path('migrations/*admin_users*'));
    File::delete($publishedFiles);

    expect($publishedFiles)->toHaveCount(3)
        ->and(array_filter($migrationNames, fn (string $name): bool => str_contains($name, 'create_admin_users')))
        ->toHaveCount(1);
});

test('it publishes the language files under the admin-lang tag', function () {
    $publishedPaths = ServiceProvider::pathsToPublish(AdminServiceProvider::class, 'admin-lang');

    expect(array_values($publishedPaths))->toBe([lang_path('vendor/admin')]);
});

test('it publishes the views under the admin-views tag', function () {
    $publishedPaths = ServiceProvider::pathsToPublish(AdminServiceProvider::class, 'admin-views');

    expect(array_values($publishedPaths))->toBe([resource_path('views/vendor/admin')]);
});

it('lets admin users manage files by default, and refuses other user models', function () {
    expect(Gate::forUser(createAdminUser())->allows('manageAdminFiles'))->toBeTrue()
        ->and(Gate::forUser(User::named('editor'))->allows('manageAdminFiles'))->toBeFalse();
});

it('types every bound route parameter with a class route tools can instantiate', function () {
    $abstractParameters = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (IlluminateRoute $route): bool => str_starts_with((string) $route->getName(), 'admin.'))
        ->flatMap(fn (IlluminateRoute $route): array => array_map(
            fn (ReflectionParameter $parameter): string => $route->getName().' $'.$parameter->getName(),
            array_filter(
                $route->signatureParameters(UrlRoutable::class),
                fn (ReflectionParameter $parameter): bool => ! (new ReflectionClass((string) Reflector::getParameterClassName($parameter)))->isInstantiable(),
            ),
        ))
        ->values()
        ->all();

    expect($abstractParameters)->toBe([]);
});
