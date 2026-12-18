<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\Ordering\Tree;
use WebtopUs\Admin\Tests\Fixtures\MenuItem;
use WebtopUs\Admin\Tests\Fixtures\MenuItemPolicy;
use WebtopUs\Admin\Tests\Fixtures\MenuItemResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(MenuItem::class, MenuItemPolicy::class);
    Admin::resources([MenuItemResource::class]);
    MenuItemResource::$reorder = null;
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    MenuItemResource::$reorder = null;
    MenuItemResource::$perPage = 25;
});

/**
 * Create menu items from a nested list of titles, numbered from 1 under each parent.
 *
 * @param  array<string, array<string, mixed>>  $tree
 * @return array<string, MenuItem>
 */
function menuItems(array $tree, ?MenuItem $parent = null): array
{
    $created = [];
    $position = 1;

    foreach ($tree as $title => $children) {
        $item = MenuItem::query()->create(['title' => $title, 'parent_id' => $parent?->getKey(), 'position' => $position++]);
        $created = [...$created, $title => $item, ...menuItems($children, $item)];
    }

    return $created;
}

/**
 * The list's tree, one title per row with a dash per level.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function menuTree(array $query = []): array
{
    $response = getJson(route('admin.api.records.index', ['menu-items', 'tree' => 1, ...$query]))->assertOk();

    return collect($response->json('data'))->map(fn (array $row): string => str_repeat('-', $row['tree']['depth'] ?? 0).$row['title'])->all();
}

/**
 * Each item's parent title and position, from the table.
 *
 * @return array<string, array{0: string|null, 1: int|null}>
 */
function menuLayout(): array
{
    $items = MenuItem::withTrashed()->orderBy('id')->get();
    $titles = $items->pluck('title', 'id');

    return $items->mapWithKeys(fn (MenuItem $item): array => [$item->title => [$titles[$item->parent_id] ?? null, $item->position]])->all();
}

/**
 * @param  array{after?: MenuItem, before?: MenuItem}  $anchor
 */
function moveMenuItem(MenuItem $item, ?MenuItem $parent, array $anchor = []): TestResponse
{
    return postJson(route('admin.api.move', 'menu-items'), [
        'id' => $item->getKey(),
        'parent' => $parent?->getKey(),
        ...array_map(fn (MenuItem $sibling): int => $sibling->getKey(), $anchor),
    ]);
}

it('lists the top level a page at a time, with everything under each item after it', function () {
    menuItems(['Home' => [], 'Shop' => ['Coffee' => ['Beans' => [], 'Ground' => []], 'Tea' => []], 'About' => [], 'Contact' => []]);

    $response = getJson(route('admin.api.records.index', ['menu-items', 'tree' => 1, 'per_page' => 10]))->assertOk()->assertJsonPath('tree', true);

    expect(menuTree())->toBe(['Home', 'Shop', '-Coffee', '--Beans', '--Ground', '-Tea', 'About', 'Contact'])
        ->and($response->json('meta.total'))->toBe(4)
        ->and($response->json('meta.from'))->toBe(1)
        ->and($response->json('meta.to'))->toBe(4)
        ->and($response->json('data.1.tree'))->toBe(['parent' => null, 'depth' => 0, 'children' => 2])
        ->and($response->json('data.2.tree'))->toBe(['parent' => MenuItem::query()->firstWhere('title', 'Shop')->getKey(), 'depth' => 1, 'children' => 2]);

    MenuItemResource::$perPage = 2;
    $second = getJson(route('admin.api.records.index', ['menu-items', 'tree' => 1, 'page' => 2]))->assertOk();

    expect(collect($second->json('data'))->pluck('title')->all())->toBe(['About', 'Contact'])
        ->and($second->json('meta'))->toMatchArray(['from' => 3, 'to' => 4, 'total' => 4, 'last_page' => 2]);
});

it('lists items under a hidden or missing parent at the top level, and leaves out hidden items', function () {
    $items = menuItems(['Home' => [], 'Hidden' => ['Orphan' => [], 'Other' => []]]);
    $items['Hidden']->update(['is_hidden' => true]);
    $items['Other']->update(['is_hidden' => true]);

    expect(menuTree())->toBe(['Home', 'Orphan']);
});

it('lists a flat page while searching, sorting, filtering or in the recycle bin', function (array $query) {
    menuItems(['Home' => [], 'Shop' => ['Coffee' => []]]);
    MenuItem::query()->firstWhere('title', 'Home')->delete();

    $response = getJson(route('admin.api.records.index', ['menu-items', 'tree' => 1, ...$query]))->assertOk()->assertJsonPath('tree', false);

    expect(collect($response->json('data'))->every(fn (array $row): bool => ! array_key_exists('tree', $row)))->toBeTrue();
})->with([
    'search' => [['search' => 'o']],
    'sort' => [['sort' => 'title']],
    'filter' => [['filters' => ['title' => 'Home']]],
    'recycle bin' => [['trashed' => 1]],
]);

it('refuses the tree on resources that are not nested', function () {
    getJson(route('admin.api.records.index', ['posts', 'tree' => 1]))->assertUnprocessable()->assertJsonValidationErrors('tree');
});

it('describes the tree in the definition, for admins who cannot drag too', function () {
    getJson(route('admin.api.resources.show', 'menu-items'))->assertJsonPath('data.tree', ['max_depth' => null])->assertJsonPath('data.reorder', true);

    MenuItemResource::$reorder = Reorder::make()->nested()->maxDepth(3)->canRun(fn (): bool => false);

    getJson(route('admin.api.resources.show', 'menu-items'))->assertJsonPath('data.tree', ['max_depth' => 3])->assertJsonPath('data.reorder', false);
    getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.tree', null);
});

it('moves an item among its siblings, changing as few positions as it can', function () {
    $items = menuItems(['One' => [], 'Two' => [], 'Three' => [], 'Four' => [], 'Five' => []]);

    moveMenuItem($items['Two'], null, ['after' => $items['Four']])->assertNoContent();

    expect(menuTree())->toBe(['One', 'Three', 'Four', 'Two', 'Five'])
        ->and(menuLayout())->toBe(['One' => [null, 1], 'Two' => [null, 5], 'Three' => [null, 3], 'Four' => [null, 4], 'Five' => [null, 6]]);

    moveMenuItem($items['Five'], null, ['before' => $items['One']])->assertNoContent();

    expect(menuTree())->toBe(['Five', 'One', 'Three', 'Four', 'Two']);
});

it('moves an item under another parent with everything under it, and records where it came from', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => ['Beans' => []], 'Tea' => []]]);

    moveMenuItem($items['Coffee'], $items['Home'])->assertNoContent();

    expect(menuTree())->toBe(['Home', '-Coffee', '--Beans', 'Shop', '-Tea']);

    $entry = AdminAuditLog::query()->latest('id')->first();

    expect($entry->event)->toBe('reordered')
        ->and($entry->meta)->toBe(['position' => ['from' => 1, 'to' => 1], 'parent' => ['from' => $items['Shop']->getKey(), 'to' => $items['Home']->getKey()]]);

    moveMenuItem($items['Beans'], null, ['after' => $items['Home']])->assertNoContent();

    expect(menuTree())->toBe(['Home', '-Coffee', 'Beans', 'Shop', '-Tea'])
        ->and(AdminAuditLog::query()->latest('id')->first()->meta['parent'])->toBe(['from' => $items['Coffee']->getKey(), 'to' => null]);
});

it('puts an item last under its parent without a sibling to place it by', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => [], 'Tea' => []]]);

    moveMenuItem($items['Home'], $items['Shop'])->assertNoContent();

    expect(menuTree())->toBe(['Shop', '-Coffee', '-Tea', '-Home']);
});

it('does nothing when the item is already in that place', function () {
    $items = menuItems(['One' => [], 'Two' => [], 'Three' => []]);

    moveMenuItem($items['Two'], null, ['after' => $items['One']])->assertNoContent();

    expect(AdminAuditLog::query()->count())->toBe(0);
});

it('numbers the siblings first when some have no position or share one', function () {
    $items = menuItems(['One' => [], 'Two' => [], 'Three' => []]);
    MenuItem::query()->update(['position' => null]);

    moveMenuItem($items['Three'], null, ['before' => $items['One']])->assertNoContent();

    expect(menuTree())->toBe(['Three', 'One', 'Two']);
});

it('refuses to put an item under itself or anything under it, and writes nothing', function (string $parent) {
    $items = menuItems(['Shop' => ['Coffee' => ['Beans' => []]]]);

    moveMenuItem($items['Shop'], $items[$parent])->assertUnprocessable()->assertJsonValidationErrors(['parent' => __('admin::ui.reorder_parent_cycle')]);

    expect(menuTree())->toBe(['Shop', '-Coffee', '--Beans']);
})->with(['Shop', 'Coffee', 'Beans']);

it('refuses a move that nests deeper than maxDepth(), counting what the item carries', function () {
    MenuItemResource::$reorder = Reorder::make()->nested()->maxDepth(3);
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => ['Beans' => []]]]);

    moveMenuItem($items['Coffee'], $items['Home'])->assertNoContent();
    moveMenuItem($items['Shop'], $items['Beans'])->assertUnprocessable()->assertJsonValidationErrors(['parent' => __('admin::ui.reorder_too_deep', ['levels' => 3])]);
    moveMenuItem($items['Home'], $items['Shop'])->assertUnprocessable()->assertJsonValidationErrors('parent');

    expect(menuTree())->toBe(['Home', '-Coffee', '--Beans', 'Shop']);
});

it('refuses records that are missing, hidden or not siblings under the new parent', function (Closure $payload, string $error) {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => []], 'Hidden' => []]);
    $items['Hidden']->update(['is_hidden' => true]);

    postJson(route('admin.api.move', 'menu-items'), $payload($items))->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(menuTree())->toBe(['Home', 'Shop', '-Coffee']);
})->with([
    'missing record' => [fn (array $items) => ['id' => 999, 'parent' => null], 'id'],
    'hidden record' => [fn (array $items) => ['id' => $items['Hidden']->id, 'parent' => null], 'id'],
    'hidden parent' => [fn (array $items) => ['id' => $items['Home']->id, 'parent' => $items['Hidden']->id], 'parent'],
    'sibling of another parent' => [fn (array $items) => ['id' => $items['Home']->id, 'parent' => null, 'after' => $items['Coffee']->id], 'after'],
    'itself as the sibling' => [fn (array $items) => ['id' => $items['Home']->id, 'parent' => null, 'before' => $items['Home']->id], 'before'],
    'both siblings' => [fn (array $items) => ['id' => $items['Home']->id, 'parent' => null, 'after' => $items['Shop']->id, 'before' => $items['Shop']->id], 'after'],
    'no parent key' => [fn (array $items) => ['id' => $items['Home']->id], 'parent'],
]);

it('needs the update ability on the item and on every sibling that makes room, and writes nothing without it', function () {
    $items = menuItems(['One' => [], 'Pinned' => [], 'Three' => []]);

    moveMenuItem($items['Three'], null, ['before' => $items['One']])->assertForbidden();
    moveMenuItem($items['Pinned'], null, ['after' => $items['Three']])->assertForbidden();

    expect(menuTree())->toBe(['One', 'Pinned', 'Three'])
        ->and(AdminAuditLog::query()->count())->toBe(0);
});

it('refuses admins who may not move items, and guests', function () {
    $items = menuItems(['One' => [], 'Two' => []]);
    $editor = auth('admin')->user();

    actingAs(User::named('viewer'), 'admin');
    moveMenuItem($items['Two'], null, ['before' => $items['One']])->assertForbidden();

    MenuItemResource::$reorder = Reorder::make()->nested()->canRun(fn (): bool => false);
    actingAs($editor, 'admin');
    moveMenuItem($items['Two'], null, ['before' => $items['One']])->assertNotFound();

    auth('admin')->logout();
    moveMenuItem($items['Two'], null, ['before' => $items['One']])->assertUnauthorized();

    expect(menuLayout())->toBe(['One' => [null, 1], 'Two' => [null, 2]]);
});

it('has no move route without nesting, and no flat reorder route with it', function () {
    $items = menuItems(['One' => [], 'Two' => []]);

    postJson(route('admin.api.move', 'posts'), ['id' => 1, 'parent' => null])->assertNotFound();
    postJson(route('admin.api.reorder', 'menu-items'), ['ids' => [$items['Two']->id, $items['One']->id]])->assertNotFound();
});

it('puts a new item last under its parent', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => []]]);

    postJson(route('admin.api.records.store', 'menu-items'), ['title' => 'Tea', 'parent' => $items['Shop']->id])->assertCreated();
    postJson(route('admin.api.records.store', 'menu-items'), ['title' => 'About'])->assertCreated();

    expect(menuTree())->toBe(['Home', 'Shop', '-Coffee', '-Tea', 'About'])
        ->and(menuLayout()['Tea'])->toBe(['Shop', 2])
        ->and(menuLayout()['About'])->toBe([null, 3]);
});

it('puts an item last under the parent a form or an inline edit gives it', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => []]]);

    putJson(route('admin.api.records.update', ['menu-items', $items['Home']]), ['title' => 'Home', 'parent' => $items['Shop']->id])->assertOk();

    expect(menuTree())->toBe(['Shop', '-Coffee', '-Home']);

    patchJson(route('admin.api.records.fields.update', ['menu-items', $items['Coffee'], 'parent']), ['parent' => null])->assertOk();

    expect(menuTree())->toBe(['Shop', '-Home', 'Coffee']);
});

it('refuses a parent from a form that makes a loop or nests too deep', function () {
    MenuItemResource::$reorder = Reorder::make()->nested()->maxDepth(2);
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => []]]);

    putJson(route('admin.api.records.update', ['menu-items', $items['Shop']]), ['title' => 'Shop', 'parent' => $items['Coffee']->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['parent' => __('admin::ui.reorder_parent_cycle')]);
    postJson(route('admin.api.records.store', 'menu-items'), ['title' => 'Beans', 'parent' => $items['Coffee']->id])
        ->assertUnprocessable()->assertJsonValidationErrors('parent');
    patchJson(route('admin.api.records.fields.update', ['menu-items', $items['Shop'], 'parent']), ['parent' => $items['Home']->id])
        ->assertUnprocessable()->assertJsonValidationErrors('parent');

    expect(menuTree())->toBe(['Home', 'Shop', '-Coffee']);
});

it('keeps the children of a deleted item, moving them into its place under its own parent', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => ['Beans' => []], 'Tea' => []], 'About' => []]);

    deleteJson(route('admin.api.records.destroy', ['menu-items', $items['Shop']]))->assertNoContent();

    expect(menuTree())->toBe(['Home', 'Coffee', '-Beans', 'Tea', 'About'])
        ->and(menuLayout())->toMatchArray(['Home' => [null, 1], 'Coffee' => [null, 2], 'Tea' => [null, 3], 'About' => [null, 4], 'Beans' => ['Coffee', 1]]);

    $entry = AdminAuditLog::query()->where('event', 'reordered')->where('auditable_id', $items['Tea']->id)->first();

    expect($entry->meta)->toBe(['position' => ['from' => 2, 'to' => 3], 'parent' => ['from' => $items['Shop']->id, 'to' => null], 'parent_deleted' => true]);
});

it('keeps the children of an item deleted for good, past a foreign key that cascades', function () {
    $items = menuItems(['Shop' => ['Coffee' => [], 'Hidden' => []]]);
    $items['Hidden']->update(['is_hidden' => true]);
    $items['Shop']->delete();
    MenuItem::withTrashed()->whereKey($items['Shop']->id)->update(['deleted_at' => now()]);

    // Children of a record already in the bin moved when it was deleted. Host code may still have left some behind.
    MenuItem::query()->whereKey([$items['Coffee']->id, $items['Hidden']->id])->update(['parent_id' => $items['Shop']->id]);

    deleteJson(route('admin.api.records.force-delete', ['menu-items', $items['Shop']]))->assertNoContent();

    expect(MenuItem::query()->whereKey([$items['Coffee']->id, $items['Hidden']->id])->whereNull('parent_id')->count())->toBe(2);
});

it('brings a restored item back last under its parent, or at the top level when its parent is gone', function () {
    $items = menuItems(['Home' => [], 'Shop' => ['Coffee' => [], 'Tea' => []]]);

    deleteJson(route('admin.api.records.destroy', ['menu-items', $items['Coffee']]))->assertNoContent();
    postJson(route('admin.api.records.store', 'menu-items'), ['title' => 'Cocoa', 'parent' => $items['Shop']->id])->assertCreated();
    postJson(route('admin.api.records.restore', ['menu-items', $items['Coffee']]))->assertOk();

    expect(menuTree())->toBe(['Home', 'Shop', '-Tea', '-Cocoa', '-Coffee']);

    deleteJson(route('admin.api.records.destroy', ['menu-items', $items['Tea']]))->assertNoContent();
    deleteJson(route('admin.api.records.destroy', ['menu-items', $items['Shop']]))->assertNoContent();
    postJson(route('admin.api.records.restore', ['menu-items', $items['Tea']]))->assertOk();

    expect(menuTree())->toBe(['Home', 'Cocoa', 'Coffee', 'Tea']);
});

it('places a record between its neighbours, or moves the shorter run of siblings to make room', function (array $positions, int $index, array $expected) {
    expect(Tree::placement($positions, $index))->toBe($expected);
})->with([
    'into a gap' => [[1, 2, 5], 2, ['position' => 3, 'shifts' => []]],
    'first, with room' => [[3, 4], 0, ['position' => 2, 'shifts' => []]],
    'last' => [[1, 2], 2, ['position' => 3, 'shifts' => []]],
    'no siblings' => [[], 0, ['position' => 1, 'shifts' => []]],
    'first, without room' => [[1, 2, 4], 0, ['position' => 1, 'shifts' => [0 => 2, 1 => 3]]],
    'the shorter run after' => [[1, 2, 3, 4, 5], 3, ['position' => 4, 'shifts' => [3 => 5, 4 => 6]]],
    'the shorter run before' => [[2, 3, 4, 5, 6, 7], 1, ['position' => 2, 'shifts' => [0 => 1]]],
    'before cannot go below 1' => [[1, 2, 3], 1, ['position' => 2, 'shifts' => [1 => 3, 2 => 4]]],
]);

it('refuses a parent column that is not plain or is the order column, and levels out of range', function (Closure $build) {
    $build();
})->with([
    'not plain' => [fn () => Reorder::make()->nested('parent_id; drop table')],
    'the order column' => [fn () => Reorder::make()->nested('position')],
    'no levels' => [fn () => Reorder::make()->nested()->maxDepth(0)],
    'too many levels' => [fn () => Reorder::make()->nested()->maxDepth(Reorder::DEPTH_LIMIT + 1)],
])->throws(InvalidArgumentException::class);
