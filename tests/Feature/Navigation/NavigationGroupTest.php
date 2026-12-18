<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Navigation\NavigationGroup;
use WebtopUs\Admin\Tests\Fixtures\ContentPostResource;
use WebtopUs\Admin\Tests\Fixtures\PinnedShopPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\ShopPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
});

it('describes a group with its label, icon and whether it starts closed', function () {
    $group = NavigationGroup::make('shop')->label(fn (): string => 'Store')->icon('store')->collapsed();

    expect($group->toDefinition())->toBe(['key' => 'shop', 'label' => 'Store', 'icon' => 'store', 'collapsed' => true]);
});

it('names a group after its key and draws a folder when nothing else is set', function () {
    expect(NavigationGroup::make('order-history')->toDefinition())
        ->toBe(['key' => 'order-history', 'label' => 'Order History', 'icon' => 'folder', 'collapsed' => false]);
});

it('reads a closure label when the group is described, so it follows the admin language', function () {
    $group = NavigationGroup::make('shop')->label(fn (): string => app()->getLocale() === 'de' ? 'Laden' : 'Shop');

    app()->setLocale('de');

    expect($group->toDefinition()['label'])->toBe('Laden');
});

it('refuses a key that is not a lowercase slug', function (string $key) {
    NavigationGroup::make($key);
})->with(['Shop', 'order history', 'shop.items', ''])->throws(InvalidArgumentException::class, 'must be a lowercase slug');

it('refuses an icon that is not a Lucide name', function () {
    NavigationGroup::make('shop')->icon('not-an-icon');
})->throws(InvalidArgumentException::class, 'is not a Lucide icon name');

it('orders declared groups as declared, then undeclared keys as they are first used', function () {
    Admin::navigationGroups([NavigationGroup::make('content'), NavigationGroup::make('shop')]);

    $keys = array_map(fn (NavigationGroup $group): string => $group->key, Admin::navigationGroupsFor(['reports', 'shop', 'content', 'reports']));

    expect($keys)->toBe(['content', 'shop', 'reports']);
});

it('replaces a group declared twice in its first place', function () {
    Admin::navigationGroups([NavigationGroup::make('shop'), NavigationGroup::make('content')]);
    Admin::navigationGroups([NavigationGroup::make('shop')->label('Store')]);

    $groups = Admin::navigationGroupsFor(['shop', 'content']);

    expect(array_map(fn (NavigationGroup $group): string => $group->resolveLabel(), $groups))->toBe(['Store', 'Content']);
});

it('leaves out declared groups no resource uses', function () {
    Admin::navigationGroups([NavigationGroup::make('shop'), NavigationGroup::make('empty')]);

    expect(array_map(fn (NavigationGroup $group): string => $group->key, Admin::navigationGroupsFor(['shop'])))->toBe(['shop']);
});

it('lists resources outside groups first, then each group in order, by navigation order within it', function () {
    Admin::resources([ContentPostResource::class, ShopPostResource::class, PinnedShopPostResource::class]);
    Admin::navigationGroups([NavigationGroup::make('shop'), NavigationGroup::make('content')]);

    actingAs(User::named('viewer'), 'admin');

    $response = getJson(route('admin.api.resources.index'))->assertOk();

    expect($response->json('data.*.uri_key'))->toBe(['posts', 'pinned-shop-posts', 'shop-posts', 'content-posts'])
        ->and($response->json('data.*.group'))->toBe([null, 'shop', 'shop', 'content']);
});

it('keeps registration order for resources without groups', function () {
    Admin::resources([ShopPostResource::class]);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.index'))
        ->assertOk()
        ->assertJsonPath('data.0.uri_key', 'posts')
        ->assertJsonPath('data.0.group', null)
        ->assertJsonPath('data.1.group', 'shop');
});

it('leaves a group out of the resource list when the user may browse none of its resources', function () {
    Admin::resources([ShopPostResource::class]);
    Gate::policy(Post::class, NavigationDenyingPolicy::class);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk()->assertJsonCount(0, 'data');
});

it('passes the frontend the groups of registered resources, in order and in the admin language', function () {
    File::ensureDirectoryExists(public_path('vendor/admin'));
    File::put(public_path('vendor/admin/admin.js'), '');

    Admin::resources([ContentPostResource::class, ShopPostResource::class]);
    Admin::navigationGroups([
        NavigationGroup::make('unused'),
        NavigationGroup::make('shop')->label(fn (): string => __('Shop'))->icon('store')->collapsed(),
    ]);

    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertOk()->assertViewHas('config.navigationGroups', [
        ['key' => 'shop', 'label' => 'Shop', 'icon' => 'store', 'collapsed' => true],
        ['key' => 'content', 'label' => 'Content', 'icon' => 'folder', 'collapsed' => false],
    ]);

    File::deleteDirectory(public_path('vendor/admin'));
});

it('lists no resource in a group by default', function () {
    expect((new PostResource)->group())->toBeNull()
        ->and((new PostResource)->navigationOrder())->toBe(0);
});

class NavigationDenyingPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}
