<?php

namespace WebtopUs\Admin\Facades;

use Illuminate\Support\Facades\Facade;
use WebtopUs\Admin\Admin as AdminManager;
use WebtopUs\Admin\Navigation\NavigationGroup;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * @method static AdminManager resources(array<int, class-string<AdminResource>> $resources)
 * @method static array<int, AdminResource> registeredResources()
 * @method static AdminResource|null findResource(string $uriKey)
 * @method static AdminManager navigationGroups(array<int, NavigationGroup> $groups)
 * @method static array<int, NavigationGroup> navigationGroupsFor(array<int, string> $keys)
 * @method static AdminManager script(string $name, string $source)
 * @method static AdminManager style(string $name, string $source)
 * @method static array<int, string> scriptUrls()
 * @method static array<int, string> styleUrls()
 *
 * @see AdminManager
 */
class Admin extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AdminManager::class;
    }
}
