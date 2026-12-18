<?php

namespace WebtopUs\Admin;

use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use ReflectionClass;
use WebtopUs\Admin\Navigation\NavigationGroup;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\Roles;

class Admin
{
    /** @var array<string, class-string<AdminResource>> */
    private array $resources = [];

    /** @var array<string, string|(Closure(): string)> */
    private array $permissions = [];

    /** @var array<string, NavigationGroup> */
    private array $navigationGroups = [];

    /** @var array<string, string> */
    private array $scripts = [];

    /** @var array<string, string> */
    private array $styles = [];

    /** @var class-string<Dashboard>|null */
    private ?string $dashboardClass = null;

    private bool $hasDiscoveredResources = false;

    private bool $hasLoadedCustomAssets = false;

    public function __construct(private readonly Container $container) {}

    /**
     * Register resources with the admin.
     *
     * @param  array<int, class-string<AdminResource>>  $resources
     *
     * @throws InvalidArgumentException when two resources share a URI key.
     */
    public function resources(array $resources): static
    {
        foreach ($resources as $resource) {
            $uriKey = $resource::uriKey();

            if (isset($this->resources[$uriKey]) && $this->resources[$uriKey] !== $resource) {
                throw new InvalidArgumentException(
                    "The URI key [{$uriKey}] is already used by [{$this->resources[$uriKey]}].",
                );
            }

            $this->resources[$uriKey] = $resource;
        }

        return $this;
    }

    /**
     * Get an instance of every registered resource.
     *
     * @return array<int, AdminResource>
     */
    public function registeredResources(): array
    {
        return array_values(array_map(
            fn (string $resource): Resource => $this->container->make($resource),
            $this->resourceClasses(),
        ));
    }

    /**
     * Declare a permission of the host's own, such as `reports.export`, so roles can grant it.
     *
     * It is listed with the global permissions on the Roles screen. Check it with Roles::permits().
     * A closure label is read when the screen is built, so it follows the admin's language.
     *
     * @param  string|(Closure(): string)  $label
     *
     * The name must not be a resource's own permission, such as `posts.view`, which Roles::catalogue() refuses.
     *
     * @throws InvalidArgumentException When the name is not two lowercase slugs joined by a dot, or is a built-in permission.
     */
    public function permission(string $name, string|Closure $label): static
    {
        if (preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*\.[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException("The permission [{$name}] must be two lowercase slugs joined by a dot, such as reports.export.");
        }

        if (in_array($name, Roles::BUILT_IN_PERMISSIONS, true)) {
            throw new InvalidArgumentException("The permission [{$name}] is built into the admin.");
        }

        $this->permissions[$name] = $label;

        return $this;
    }

    /**
     * Get the host's permissions, as name => label, in the order they were declared.
     *
     * @return array<string, string>
     */
    public function declaredPermissions(): array
    {
        return array_map(fn (string|Closure $label): string => is_string($label) ? $label : $label(), $this->permissions);
    }

    /**
     * Whether the host declared this permission.
     */
    public function declaresPermission(string $name): bool
    {
        return isset($this->permissions[$name]);
    }

    /**
     * Declare sidebar groups, in the order the sidebar shows them. Resources join one by returning its key from group().
     *
     * Declaring a key again replaces that group in its first place.
     *
     * @param  array<int, NavigationGroup>  $groups
     */
    public function navigationGroups(array $groups): static
    {
        foreach ($groups as $group) {
            $this->navigationGroups[$group->key] = $group;
        }

        return $this;
    }

    /**
     * Get the groups for these keys in sidebar order: the declared groups in the order they were declared,
     * then keys nobody declared in the order given.
     *
     * @param  array<int, string>  $keys
     * @return array<int, NavigationGroup>
     */
    public function navigationGroupsFor(array $keys): array
    {
        $keys = array_values(array_unique($keys));
        $groups = array_values(array_filter($this->navigationGroups, fn (NavigationGroup $group): bool => in_array($group->key, $keys, true)));

        foreach ($keys as $key) {
            if (! isset($this->navigationGroups[$key])) {
                $groups[] = NavigationGroup::make($key);
            }
        }

        return $groups;
    }

    /**
     * Get the groups the registered resources are listed in, in sidebar order.
     *
     * @return array<int, NavigationGroup>
     */
    public function sidebarNavigationGroups(): array
    {
        $keys = array_map(fn (AdminResource $resource): ?string => $resource->group(), $this->registeredResources());

        return $this->navigationGroupsFor(array_values(array_filter($keys, is_string(...))));
    }

    /**
     * Put resources in sidebar order: those outside any group first, then each group in the order of navigationGroupsFor(),
     * and within each, by navigationOrder(), keeping registration order between equal values.
     *
     * @param  array<int, AdminResource>  $resources
     * @return array<int, AdminResource>
     */
    public function inNavigationOrder(array $resources): array
    {
        $groups = $this->navigationGroupsFor(array_values(array_filter(
            array_map(fn (AdminResource $resource): ?string => $resource->group(), $resources),
            is_string(...),
        )));
        $groupPositions = array_flip(array_map(fn (NavigationGroup $group): string => $group->key, $groups));
        $positions = array_keys($resources);

        usort($positions, function (int $first, int $second) use ($resources, $groupPositions): int {
            $firstGroup = $resources[$first]->group();
            $secondGroup = $resources[$second]->group();

            return [$firstGroup === null ? -1 : $groupPositions[$firstGroup], $resources[$first]->navigationOrder(), $first]
                <=> [$secondGroup === null ? -1 : $groupPositions[$secondGroup], $resources[$second]->navigationOrder(), $second];
        });

        return array_map(fn (int $position): AdminResource => $resources[$position], $positions);
    }

    /**
     * Use this class for the dashboard, in place of the one found in the resources directory.
     *
     * @param  class-string<Dashboard>  $dashboard
     *
     * @throws InvalidArgumentException When the class does not extend Dashboard.
     */
    public function dashboard(string $dashboard): static
    {
        if ($dashboard !== Dashboard::class && ! is_subclass_of($dashboard, Dashboard::class)) {
            throw new InvalidArgumentException("[{$dashboard}] must extend ".Dashboard::class.'.');
        }

        $this->dashboardClass = $dashboard;

        return $this;
    }

    /**
     * Get the dashboard: the registered class, else Dashboard in the resources namespace, else an empty one.
     */
    public function currentDashboard(): Dashboard
    {
        if ($this->dashboardClass !== null) {
            return $this->container->make($this->dashboardClass);
        }

        $discovered = trim((string) config('admin.resources.namespace'), '\\').'\\Dashboard';

        return is_string(config('admin.resources.path')) && class_exists($discovered) && is_subclass_of($discovered, Dashboard::class)
            ? $this->container->make($discovered)
            : new Dashboard;
    }

    /**
     * Load a plugin script on admin pages, from a file path or a URL.
     */
    public function script(string $name, string $source): static
    {
        $this->scripts[$name] = $source;

        return $this;
    }

    /**
     * Load a plugin stylesheet on admin pages, from a file path or a URL.
     */
    public function style(string $name, string $source): static
    {
        $this->styles[$name] = $source;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function scriptUrls(): array
    {
        $this->loadCustomAssets();

        return $this->assetUrls('scripts', $this->scripts);
    }

    /**
     * @return array<int, string>
     */
    public function styleUrls(): array
    {
        $this->loadCustomAssets();

        return $this->assetUrls('styles', $this->styles);
    }

    /**
     * Find the file behind a registered plugin asset.
     *
     * Only registered names resolve, so a request can never choose a path.
     */
    public function pluginAssetPath(string $type, string $name): ?string
    {
        $this->loadCustomAssets();

        $source = ($type === 'scripts' ? $this->scripts : $this->styles)[$name] ?? null;

        return $source !== null && is_file($source) ? $source : null;
    }

    /**
     * Get every resource class, finding those in the configured directory on first use.
     *
     * @return array<string, class-string<AdminResource>>
     */
    private function resourceClasses(): array
    {
        if (! $this->hasDiscoveredResources) {
            $this->hasDiscoveredResources = true;

            // The built-in screens go first, so the sidebar lists them right after the dashboard.
            $registered = $this->resources;
            $this->resources = [];
            $this->resources($this->builtInResources());
            $this->resources(array_values($registered));
            $this->resources($this->discoverResources());
        }

        return $this->resources;
    }

    /**
     * The Roles screen while admin.roles is on, and the Admin users screen while admin.users or admin.roles is on,
     * because roles are given there, before every other resource.
     *
     * @return array<int, class-string<AdminResource>>
     */
    private function builtInResources(): array
    {
        $resources = [
            Roles::isEnabled() ? config('admin.roles.resource') : null,
            config('admin.users.enabled') || Roles::isEnabled() ? config('admin.users.resource') : null,
        ];

        return array_values(array_filter($resources, fn (mixed $resource): bool => is_string($resource) && is_subclass_of($resource, AdminResource::class)));
    }

    /**
     * @return array<int, class-string<AdminResource>>
     */
    private function discoverResources(): array
    {
        $path = config('admin.resources.path');

        if (! is_string($path)) {
            return [];
        }

        $namespace = trim((string) config('admin.resources.namespace'), '\\');
        $resources = [];

        foreach (glob(rtrim($path, '/').'/*.php') ?: [] as $file) {
            $class = $namespace.'\\'.pathinfo($file, PATHINFO_FILENAME);

            if (class_exists($class) && is_subclass_of($class, Resource::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $resources[] = $class;
            }
        }

        return $resources;
    }

    /**
     * Load fields compiled from admin:publish, so a host's build works with no registration.
     */
    private function loadCustomAssets(): void
    {
        if ($this->hasLoadedCustomAssets) {
            return;
        }

        $this->hasLoadedCustomAssets = true;

        if (is_file($script = resource_path('admin/dist/custom.js'))) {
            $this->script('custom', $script);
        }

        if (is_file($style = resource_path('admin/dist/custom.css'))) {
            $this->style('custom', $style);
        }
    }

    /**
     * @param  array<string, string>  $sources
     * @return array<int, string>
     */
    private function assetUrls(string $type, array $sources): array
    {
        $urls = [];

        foreach ($sources as $name => $source) {
            $urls[] = is_file($source)
                ? route('admin.plugins.asset', ['type' => $type, 'name' => $name, 'v' => md5_file($source)])
                : $source;
        }

        return $urls;
    }

    /**
     * Find a registered resource by its URI key.
     */
    public function findResource(string $uriKey): ?Resource
    {
        $resource = $this->resourceClasses()[$uriKey] ?? null;

        return $resource === null ? null : $this->container->make($resource);
    }
}
