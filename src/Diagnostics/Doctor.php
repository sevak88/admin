<?php

namespace WebtopUs\Admin\Diagnostics;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionClass;
use Throwable;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Backups\Backups;
use WebtopUs\Admin\Console\AiCommand;
use WebtopUs\Admin\Console\PublishCommand;
use WebtopUs\Admin\Fields\Address;
use WebtopUs\Admin\Fields\ChoosesRelatedRecords;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Location;
use WebtopUs\Admin\Fields\ShowsRelatedRecords;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Maps\Geocoder;
use WebtopUs\Admin\Maps\MapProvider;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\HoldsAdminRoles;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Support\LegacyNamespace;
use WebtopUs\Admin\Support\Turnstile;
use WebtopUs\Admin\Widgets\Widget;

/**
 * Checks a host's admin set-up and explains what is wrong, for admin:doctor.
 *
 * Every check catches its own failures, so one broken resource or a missing
 * database never hides what the other checks would find.
 */
class Doctor
{
    public function __construct(private readonly Admin $admin, private readonly Filesystem $files) {}

    /**
     * Run every check, in the order they are shown.
     *
     * @return list<CheckResult>
     */
    public function run(): array
    {
        $resources = $this->resources();

        $results = [
            $this->check('assets', 'Setup', 'The compiled assets are published and current', fn (): array => $this->checkAssets()),
            $this->check('migrations', 'Setup', "The admin's migrations have run", fn (): array => $this->checkMigrations()),
            $this->check('admins', 'Setup', 'An admin can log in', fn (): array => $this->checkAdmins()),
            $this->check('roles', 'Setup', 'Roles are set up, or off', fn (): array => $this->checkRoles()),
            $this->check('turnstile', 'Setup', 'Cloudflare Turnstile is set up, or off', fn (): array => $this->checkTurnstile()),
            $this->check('backups', 'Setup', 'Backups are set up, or off', fn (): array => $this->checkBackups()),
            $this->check('namespace', 'Setup', "Your code uses the package's current class names", fn (): array => $this->checkLegacyNamespace()),
            $this->check('maps', 'Setup', 'The map providers of address and location fields are set up', fn (): array => $this->checkMaps($resources['resources'])),
            $this->check('discovery', 'Resources', 'Every resource class is registered', fn (): array => $this->checkDiscovery($resources['resources'])),
        ];

        if ($resources['error'] !== null) {
            $results[] = new CheckResult('registry', 'Resources', 'The resources can be registered', [$resources['error']]);
        }

        foreach ($resources['resources'] as $resource) {
            $results[] = $this->check('resource:'.$resource::uriKey(), 'Resources', $resource::class, fn (): array => $this->checkResource($resource, $resources['resources']));
        }

        return [
            ...$results,
            $this->check('dashboard', 'Dashboard', 'The dashboard widgets are valid', fn (): array => $this->checkDashboard()),
            $this->check('published', 'Customising', 'Published files match the package they came from', fn (): array => $this->checkPublished()),
            $this->check('custom-build', 'Customising', 'Published and custom components are built', fn (): array => $this->checkCustomBuild()),
            $this->check('ai', 'Customising', 'The AI agent files match this version', fn (): array => $this->checkAiFiles()),
        ];
    }

    /**
     * @param  Closure(): list<Finding>  $check
     */
    private function check(string $key, string $section, string $label, Closure $check): CheckResult
    {
        try {
            $findings = $check();
        } catch (Throwable $exception) {
            $findings = [Finding::error('The check failed: '.$exception->getMessage(), 'Fix this first, then run admin:doctor again.')];
        }

        return new CheckResult($key, $section, $label, $findings);
    }

    /**
     * @return array{resources: list<AdminResource>, error: ?Finding}
     */
    private function resources(): array
    {
        try {
            return ['resources' => array_values($this->admin->registeredResources()), 'error' => null];
        } catch (Throwable $exception) {
            return ['resources' => [], 'error' => Finding::error($exception->getMessage(), 'No resource can load until this is fixed.')];
        }
    }

    /**
     * @return list<Finding>
     */
    private function checkAssets(): array
    {
        $source = dirname(__DIR__, 2).'/dist';
        $target = public_path('vendor/admin');

        if (! $this->files->exists($target.'/admin.js')) {
            return [Finding::error('The compiled assets are not published, so the admin shows a blank page.', 'Run php artisan admin:install, or php artisan vendor:publish --tag=admin-assets --force.')];
        }

        $stale = [];

        foreach ($this->files->files($source) as $file) {
            $published = $target.'/'.$file->getFilename();

            if (! $this->files->exists($published) || md5_file($published) !== md5_file($file->getPathname())) {
                $stale[] = $file->getFilename();
            }
        }

        return $stale === [] ? [] : [Finding::warning(
            'The published assets differ from the installed package: '.implode(', ', $stale).'.',
            'Run php artisan vendor:publish --tag=admin-assets --force. admin:install adds this to composer.json, so composer update does it.',
        )];
    }

    /**
     * @return list<Finding>
     */
    private function checkMigrations(): array
    {
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return [Finding::error('The database has no migrations table, so the admin has no tables.', 'Run php artisan migrate.')];
        }

        $ran = $migrator->getRepository()->getRan();
        $pending = array_values(array_filter(
            array_map(fn (string $path): string => basename($path, '.php'), $this->files->glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: []),
            fn (string $migration): bool => ! in_array($migration, $ran, true),
        ));

        return $pending === [] ? [] : [Finding::error(
            count($pending).' of the admin\'s migrations have not run: '.implode(', ', $pending).'.',
            'Run php artisan migrate.',
        )];
    }

    /**
     * @return list<Finding>
     */
    private function checkAdmins(): array
    {
        $userModel = config('admin.user_model');

        if (! is_string($userModel) || ! is_subclass_of($userModel, Model::class)) {
            return [Finding::error('admin.user_model is not an Eloquent model class.', 'Set it to WebtopUs\Admin\Models\AdminUser, or your own model, in config/admin.php.')];
        }

        $model = new $userModel;

        if (! Schema::hasTable($model->getTable())) {
            return [];
        }

        $first = $model->newQuery()->first();

        if (! $first instanceof Authenticatable) {
            return [Finding::warning('There is no admin account yet, so nobody can log in.', 'Run php artisan admin:make-user.')];
        }

        if (! Gate::forUser($first)->allows('viewAdmin')) {
            return [Finding::warning(
                "The viewAdmin gate refuses the first admin, {$first->getAttribute('email')}.",
                'Check the gate in your service provider. With your own user_model, the default gate refuses everyone until you define viewAdmin.',
            )];
        }

        return [];
    }

    /**
     * @return list<Finding>
     */
    private function checkRoles(): array
    {
        if (! Roles::isEnabled()) {
            return [];
        }

        $userModel = config('admin.user_model');

        if (! is_string($userModel) || ! is_subclass_of($userModel, HoldsAdminRoles::class)) {
            return [Finding::error('Roles are on, but the user model does not implement HoldsAdminRoles, so every admin is refused everything.', 'Add the HoldsAdminRoles interface and the HasAdminRoles trait to the model, or set ADMIN_ROLES=false.')];
        }

        if (! Roles::hasTables()) {
            return [];
        }

        return Roles::superAdminKeys() === [] ? [Finding::error(
            'Roles are on, but no admin has a super role, so nobody can manage roles.',
            'Run php artisan admin:roles, which gives every current admin the super role, or admin:make-user --super.',
        )] : [];
    }

    /**
     * @return list<Finding>
     */
    private function checkTurnstile(): array
    {
        $siteKey = Turnstile::siteKey();
        $secretKey = Turnstile::secretKey();

        if ($siteKey === '' && $secretKey === '') {
            return [];
        }

        if (! Turnstile::isEnabled()) {
            $missing = $siteKey === '' ? 'ADMIN_TURNSTILE_SITE_KEY' : 'ADMIN_TURNSTILE_SECRET_KEY';

            return [Finding::error("Only one Turnstile key is set, so the auth pages have no check. {$missing} is empty.", 'Set both keys from the Cloudflare dashboard, or neither.')];
        }

        $findings = [];
        $pages = array_values((array) config('admin.turnstile.pages'));
        $unknown = array_diff($pages, Turnstile::PAGES);

        if ($unknown !== []) {
            $findings[] = Finding::error('admin.turnstile.pages has names that are not pages: '.implode(', ', $unknown).'.', 'Use '.implode(', ', Turnstile::PAGES).'.');
        }

        // Cloudflare's published test keys start with a digit and x followed by zeros, and one secret accepts anybody.
        if (app()->isProduction() && preg_match('/^[123]x0{10}/', $secretKey) === 1) {
            $findings[] = Finding::error('ADMIN_TURNSTILE_SECRET_KEY is one of Cloudflare\'s test keys, which do not stop bots.', 'Create a widget in the Cloudflare dashboard and use its keys.');
        }

        // A page copied before the check existed shows no widget, so the server refuses everyone who uses it.
        foreach (array_intersect(Turnstile::PAGES, $pages) as $page) {
            $copy = resource_path("views/vendor/admin/{$page}.blade.php");

            if ($this->files->exists($copy) && ! str_contains($this->files->get($copy), 'auth.turnstile')) {
                $findings[] = Finding::error(
                    "Your copy of the {$page} page does not show the Turnstile check, so nobody can send its form.",
                    "Add <x-admin::auth.turnstile page=\"{$page}\" /> above the button in {$this->relativePath($copy)}.",
                );
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function checkBackups(): array
    {
        if (! config('admin.backups.enabled')) {
            return [];
        }

        if (! Backups::isInstalled()) {
            return [Finding::error('admin.backups.enabled is on, but spatie/laravel-backup is not installed, so the Backups screen is hidden.', 'Run composer require spatie/laravel-backup, or turn ADMIN_BACKUPS off.')];
        }

        $findings = [];

        foreach (Backups::disks() as $disk) {
            if (! is_array(config("filesystems.disks.{$disk}"))) {
                $findings[] = Finding::error("backup.backup.destination.disks names the disk [{$disk}], which config/filesystems.php does not define.", 'Add the disk to config/filesystems.php, or remove it from config/backup.php.');
            }
        }

        $connection = config('admin.backups.connection') ?? config('queue.default');

        if ($connection === 'sync') {
            $findings[] = Finding::warning('Backups run on the sync queue connection, so a backup started from the admin runs while the admin waits, and a large one can hit the web server\'s timeout.', 'Run a queue worker and set ADMIN_BACKUPS_CONNECTION, or QUEUE_CONNECTION, to a real queue.');
        }

        return $findings;
    }

    /**
     * The providers that Address and Location fields use, which only fail once someone opens a form.
     *
     * @param  list<AdminResource>  $resources
     * @return list<Finding>
     */
    private function checkMaps(array $resources): array
    {
        $uses = [];

        foreach ($resources as $resource) {
            foreach ($resource->flatFields() as $field) {
                if ($field instanceof Address || $field instanceof Location) {
                    try {
                        $provider = $field->mapProvider();
                    } catch (InvalidArgumentException $exception) {
                        return [Finding::error($exception->getMessage(), 'Add the provider to admin.maps.providers, or fix provider() on the field.', $resource::class)];
                    }

                    $uses[$provider->name] = [
                        'provider' => $provider,
                        'searches' => ($uses[$provider->name]['searches'] ?? false) || $field->searchesPlaces(),
                        'draws' => ($uses[$provider->name]['draws'] ?? false) || ! $field instanceof Address || $field->hasCoordinates(),
                    ];
                }
            }
        }

        $findings = [];

        foreach ($uses as $name => ['provider' => $provider, 'searches' => $searches, 'draws' => $draws]) {
            $class = $provider->geocoderClass();
            $options = $provider->browserOptions();

            if ($searches && ($class === null || ! is_subclass_of($class, Geocoder::class))) {
                $findings[] = Finding::error("The [{$name}] map provider names no geocoder, so its place search fails.", 'Set its geocoder to photon, nominatim, google, or a class implementing '.Geocoder::class.'.');
            }

            if ($searches && $class === MapProvider::GEOCODERS['google'] && ! is_string(config("admin.maps.providers.{$name}.key"))) {
                $findings[] = Finding::error("The [{$name}] map provider has no server key, so its place search fails.", 'Set ADMIN_GOOGLE_MAPS_KEY to a key with the Places API (New) turned on.');
            }

            if ($draws && $options['driver'] === 'google' && ! is_string($options['key'] ?? null)) {
                $findings[] = Finding::error("The [{$name}] map provider has no browser key, so its maps do not draw.", 'Set ADMIN_GOOGLE_MAPS_BROWSER_KEY to a key with the Maps JavaScript API, restricted to your admin\'s address.');
            }

            if ($draws && $options['driver'] === 'leaflet' && ! str_contains((string) ($options['tiles'] ?? '{z}/{x}/{y}'), '{z}')) {
                $findings[] = Finding::error("The [{$name}] map provider's tiles address has no {z}, {x} and {y}, so its maps stay empty.", 'Use an address such as https://tile.openstreetmap.org/{z}/{x}/{y}.png.');
            }
        }

        return $findings;
    }

    /**
     * Resource classes in subfolders of the resources folder, which discovery does not scan.
     *
     * @param  list<AdminResource>  $resources
     * @return list<Finding>
     */
    private function checkDiscovery(array $resources): array
    {
        $path = config('admin.resources.path');
        $namespace = config('admin.resources.namespace');

        if (! is_string($path) || ! is_string($namespace) || ! $this->files->isDirectory($path)) {
            return [];
        }

        $registered = array_map(fn (AdminResource $resource): string => $resource::class, $resources);
        $findings = [];

        foreach ($this->files->allFiles($path) as $file) {
            if ($file->getRelativePath() === '' || ! str_ends_with($file->getFilename(), 'Resource.php')) {
                continue;
            }

            $class = rtrim($namespace, '\\').'\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (class_exists($class) && is_subclass_of($class, AdminResource::class) && ! (new ReflectionClass($class))->isAbstract() && ! in_array($class, $registered, true)) {
                $findings[] = Finding::warning(
                    "{$class} is in a subfolder, which discovery does not scan, so the admin does not show it.",
                    "Move it into {$this->relativePath($path)}, or register it with Admin::resources([{$class}::class]) in a service provider.",
                    $class,
                );
            }
        }

        return $findings;
    }

    /**
     * @param  list<AdminResource>  $resources
     * @return list<Finding>
     */
    private function checkResource(AdminResource $resource, array $resources): array
    {
        try {
            $this->buildDefinition($resource);
        } catch (Throwable $exception) {
            return [Finding::error(
                $exception->getMessage(),
                'The list, forms and API of this resource fail until it is fixed. '.class_basename($exception).' in '.$this->relativePath($exception->getFile()).':'.$exception->getLine().'.',
                $resource::class,
            )];
        }

        return [
            ...$this->checkPolicy($resource),
            ...$this->checkColumns($resource),
            ...$this->checkRelationships($resource, $resources),
            ...$this->checkViews($resource),
        ];
    }

    /**
     * Read everything the resource's definition reads, so a misconfiguration throws here rather than in a browser.
     */
    private function buildDefinition(AdminResource $resource): void
    {
        foreach ($resource->flatFields() as $field) {
            $field->toDefinition();
        }

        $resource->layout();
        $resource->screenViews();
        $resource->pageSizes();
        $resource->searchableAttributes();

        foreach ($resource->fieldsFor(FieldContext::Index) as $column) {
            $column->toDefinition();
            $resource->inlineEditField($column->attribute);
        }

        $this->refuseRepeatedKeys('filter', array_map(fn (Filter $filter): string => $filter->key, $resource->filters()));
        $this->refuseRepeatedKeys('action', array_map(fn (Action $action): string => $action->key, $resource->actions()));
        $this->refuseRepeatedKeys('bulk action', array_map(fn (BulkAction $action): string => $action->key, $resource->bulkActions()));

        array_map(fn (Filter $filter): array => $filter->toDefinition(), $resource->filters());
        array_map(fn (Action $action): array => $action->toDefinition(), array_filter($resource->actions(), fn (Action $action): bool => ! $action->isLink()));
        array_map(fn (BulkAction $action): array => $action->toDefinition(), $resource->bulkActions());

        $resource->export()?->columnsFor($resource);
        $resource->duplicate()?->fieldsFor($resource);
        $resource->audit()?->fieldsFor($resource);
        $resource->reorder();
        $resource->globalSearch();
    }

    /**
     * @param  array<array-key, string>  $keys
     */
    private function refuseRepeatedKeys(string $kind, array $keys): void
    {
        $repeated = array_keys(array_filter(array_count_values($keys), fn (int $count): bool => $count > 1));

        if ($repeated !== []) {
            throw new \LogicException("Two {$kind}s share the key [".implode(', ', $repeated).']. Pass a key as the second argument of make().');
        }
    }

    /**
     * @return list<Finding>
     */
    private function checkPolicy(AdminResource $resource): array
    {
        if (self::isBuiltIn($resource)) {
            return [];
        }

        $model = $resource::model();
        $policy = Gate::getPolicyFor($model);

        if ($policy === null) {
            return Roles::isEnabled() ? [] : [Finding::error(
                "{$model} has no policy, so every admin is refused this resource.",
                'Add app/Policies/'.class_basename($model).'Policy.php with viewAny, view, create, update and delete methods that type-hint WebtopUs\Admin\Models\AdminUser, or register yours with Gate::policy(). Do not re-run admin:resource --force for this: it overwrites the resource.',
                $resource::class,
            )];
        }

        if (method_exists($policy, 'before') || method_exists($policy, '__call')) {
            return [];
        }

        $denied = array_map(fn (RecordAction $action): string => $action->value, $resource->deniedActions());
        $abilities = ['viewAny', 'view', 'create', 'update', 'delete'];

        if ($resource->showsTrashedRecords()) {
            $abilities = [...$abilities, 'restore', 'forceDelete'];
        }

        $missing = array_values(array_filter(
            $abilities,
            fn (string $ability): bool => ! in_array($ability, $denied, true) && ! method_exists($policy, $ability),
        ));

        return $missing === [] ? [] : [Finding::warning(
            $policy::class.' has no '.implode(', ', $missing).' method, so those are refused for every admin.',
            'Add the methods, or list the actions in deniedActions() to hide their buttons.',
            $resource::class,
        )];
    }

    /**
     * Searched and sorted attributes must be columns, or the list fails with a database error.
     *
     * @return list<Finding>
     */
    private function checkColumns(AdminResource $resource): array
    {
        $table = $resource::newModel()->getTable();

        if (! Schema::hasTable($table)) {
            return [Finding::error("The table [{$table}] does not exist.", 'Run php artisan migrate, or check the model.', $resource::class)];
        }

        $columns = Schema::getColumnListing($table);
        $findings = [];

        foreach (['searched' => $resource->searchableAttributes(), 'sorted' => $resource->sortableAttributes()] as $use => $attributes) {
            $missing = array_values(array_filter(
                array_unique($attributes),
                fn (string $attribute): bool => ! in_array(Str::before($attribute, '->'), $columns, true),
            ));

            if ($missing !== []) {
                $findings[] = Finding::error(
                    "[{$table}] has no column ".implode(', ', $missing).", which the list {$use} by, so the list fails.",
                    $use === 'searched' ? 'Remove searchable() from those fields, or fix searchableAttributes().' : 'Remove sortable() from those fields.',
                    $resource::class,
                );
            }
        }

        return $findings;
    }

    /**
     * Relationship fields need the model's method and a registered related resource.
     *
     * @param  list<AdminResource>  $resources
     * @return list<Finding>
     */
    private function checkRelationships(AdminResource $resource, array $resources): array
    {
        $model = $resource::newModel();
        $registered = array_map(fn (AdminResource $registeredResource): string => $registeredResource::class, $resources);
        $findings = [];

        foreach ($resource->flatFields() as $field) {
            $showsRelated = in_array(ShowsRelatedRecords::class, class_uses_recursive($field), true);
            $method = $showsRelated ? $field->attribute : $field->relationship();

            if ($method !== null && ! method_exists($model, Str::before($method, '.'))) {
                $findings[] = Finding::error(
                    $field::class.' ['.$field->attribute.'] needs a '.Str::before($method, '.').'() relationship on '.$model::class.'.',
                    'Add the relationship method to the model, or pass its name as the second argument of make().',
                    $resource::class,
                );

                continue;
            }

            if (! $field instanceof ChoosesRelatedRecords && ! $showsRelated) {
                continue;
            }

            $related = $this->relatedResourceOf($field);

            if ($related !== null && ! in_array($related, $registered, true)) {
                $findings[] = Finding::error(
                    $field::class.' ['.$field->attribute."] uses {$related}, which is not registered, so its choices and links fail.",
                    'Put the resource in the resources folder, or register it with Admin::resources().',
                    $resource::class,
                );
            }
        }

        return $findings;
    }

    /**
     * Views named in views() need a Blade view Laravel finds, or a component the shared build registers.
     *
     * @return list<Finding>
     */
    private function checkViews(AdminResource $resource): array
    {
        $findings = [];

        foreach ($resource->screenViews() as $screen => $view) {
            if (! $view->isVue) {
                if (! view()->exists($view->name)) {
                    $findings[] = Finding::error(
                        "views() names the Blade view [{$view->name}] for the {$screen} screen, which does not exist, so the screen fails.",
                        "Run php artisan admin:view {$view->name}, or fix the name.",
                        $resource::class,
                    );
                }

                continue;
            }

            // Only a warning, because a plugin's own script may register the component.
            if (! $this->files->exists($view->componentPath())) {
                $findings[] = Finding::warning(
                    "views() names [{$view->name}.vue] for the {$screen} screen, which is not in resources/admin/views, so the screen fails unless a plugin registers it.",
                    "Run php artisan admin:view {$view->name}.vue, or fix the path.",
                    $resource::class,
                );
            } elseif (! $this->files->exists($entry = resource_path('admin/index.js')) || ! str_contains($this->files->get($entry), 'views/')) {
                $findings[] = Finding::warning(
                    "resources/admin/index.js does not register the views folder, so [{$view->name}.vue] is not in the build.",
                    'Run php artisan admin:view with any new path, which adds the lines, or copy them from the package\'s stubs/custom/index.js.',
                    $resource::class,
                );
            }
        }

        return $findings;
    }

    private function relatedResourceOf(Field $field): ?string
    {
        if (! method_exists($field, 'relatedResource')) {
            return null;
        }

        $related = $field->relatedResource();

        return $related instanceof AdminResource ? $related::class : null;
    }

    /**
     * @return list<Finding>
     */
    private function checkDashboard(): array
    {
        $widgets = $this->admin->currentDashboard()->widgets();

        $this->refuseRepeatedKeys('widget', array_map(fn (Widget $widget): string => $widget->key, $widgets));

        foreach ($widgets as $widget) {
            $widget->definition();
        }

        return [];
    }

    /**
     * @return list<Finding>
     */
    private function checkPublished(): array
    {
        $publish = app(PublishCommand::class);
        $publish->setLaravel(app());
        $outdated = $publish->outdatedItems($this->files);

        return $outdated === [] ? [] : [Finding::warning(
            'The package changed '.implode(', ', $outdated).' since you published '.(count($outdated) === 1 ? 'it' : 'them').'.',
            'Compare your copy with the package, then run php artisan admin:publish {item} --force or update it by hand. admin:publish --list shows every status.',
        )];
    }

    /**
     * Files of the host that still name classes under Sevak88\Admin, which resolve only through deprecated aliases.
     *
     * @return list<Finding>
     */
    private function checkLegacyNamespace(): array
    {
        $legacy = rtrim(LegacyNamespace::OLD, '\\');
        $found = [];

        foreach ([app_path(), config_path(), base_path('routes'), database_path(), base_path('bootstrap'), resource_path('views'), base_path('tests')] as $folder) {
            if (! $this->files->isDirectory($folder)) {
                continue;
            }

            foreach ($this->files->allFiles($folder) as $file) {
                if (str_ends_with($file->getFilename(), '.php') && str_contains($file->getContents(), $legacy.'\\')) {
                    $found[] = $this->relativePath($file->getPathname());
                }
            }
        }

        sort($found);

        return $found === [] ? [] : [Finding::warning(
            count($found).' '.(count($found) === 1 ? 'file names' : 'files name').' the old Sevak88\\Admin classes, which work only through deprecated aliases: '.implode(', ', array_slice($found, 0, 10)).(count($found) > 10 ? ', and '.(count($found) - 10).' more' : '').'.',
            'Replace Sevak88\\Admin with WebtopUs\\Admin in them. The aliases are removed in 2.0.',
        )];
    }

    /**
     * @return list<Finding>
     */
    private function checkCustomBuild(): array
    {
        $root = resource_path('admin');

        if (! $this->files->exists($root.'/index.js')) {
            return [];
        }

        $build = $root.'/dist/custom.js';
        $hint = 'Run npx vite build --config resources/admin/vite.config.js, and commit resources/admin/dist or build it on deploy.';

        if (! $this->files->exists($build)) {
            return [Finding::warning('resources/admin has components but no build, so the admin still uses its own versions.', $hint)];
        }

        $sources = [$root.'/index.js'];

        foreach (['fields', 'parts', 'views', 'widgets'] as $folder) {
            if ($this->files->isDirectory("{$root}/{$folder}")) {
                $sources = [...$sources, ...array_map(fn (\SplFileInfo $file): string => $file->getPathname(), $this->files->allFiles("{$root}/{$folder}"))];
            }
        }

        $newest = max(array_map(fn (string $source): int => (int) filemtime($source), $sources));

        return $newest > (int) filemtime($build)
            ? [Finding::warning('Components in resources/admin changed after the last build, so the admin shows the older versions.', $hint)]
            : [];
    }

    /**
     * @return list<Finding>
     */
    private function checkAiFiles(): array
    {
        if (class_exists('Laravel\Boost\BoostServiceProvider')) {
            return [];
        }

        $stale = [];
        $section = AiCommand::section($this->files);

        foreach (AiCommand::installedAgents($this->files) as $agent) {
            $details = AiCommand::AGENTS[$agent];
            $guidelines = base_path($details['guidelines']);

            if ($this->files->exists($guidelines) && ! str_contains($this->files->get($guidelines), $section)) {
                $stale[] = $details['guidelines'];
            }

            if ($details['skills'] !== null && ! $this->sameFolder(AiCommand::sourcePath('skills/'.AiCommand::SKILL), base_path($details['skills'].'/'.AiCommand::SKILL))) {
                $stale[] = $details['skills'].'/'.AiCommand::SKILL;
            }
        }

        $stale = array_values(array_unique($stale));

        return $stale === [] ? [] : [Finding::warning(
            'The AI agent files are from another version of the package: '.implode(', ', $stale).'.',
            'Run php artisan admin:ai, or php artisan admin:install, which refreshes them.',
        )];
    }

    private function sameFolder(string $source, string $target): bool
    {
        $read = fn (string $folder): array => collect($this->files->allFiles($folder))
            ->mapWithKeys(fn (\SplFileInfo $file): array => [Str::after($file->getPathname(), $folder) => md5_file($file->getPathname())])
            ->sortKeys()
            ->all();

        return $this->files->isDirectory($target) && $read($source) === $read($target);
    }

    /**
     * Whether the package itself registers this resource, such as the roles and users screens.
     */
    public static function isBuiltIn(AdminResource $resource): bool
    {
        return str_starts_with((string) (new ReflectionClass($resource))->getFileName(), dirname(__DIR__).DIRECTORY_SEPARATOR);
    }

    private function relativePath(string $path): string
    {
        return Str::after($path, rtrim(base_path(), '/').'/');
    }
}
