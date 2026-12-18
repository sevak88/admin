<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\HasOne;
use WebtopUs\Admin\Tests\Fixtures\Accessory;
use WebtopUs\Admin\Tests\Fixtures\AccessoryResource;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryWithAccessoryResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\ScopedAccessoryResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Gate::policy(Accessory::class, OpenPolicy::class);
    Admin::resources([CategoryWithAccessoryResource::class, AccessoryResource::class, ScopedAccessoryResource::class]);
    actingAs(User::named('viewer'), 'admin');
});

function categoryWithAccessories(string $name, array $accessoryNames = []): Category
{
    $category = Category::query()->create(['name' => $name]);

    foreach ($accessoryNames as $accessoryName) {
        Accessory::query()->create(['name' => $accessoryName, 'category_id' => $category->getKey()]);
    }

    return $category;
}

function relatedAccessory(Category $category, string $attribute = 'accessory'): TestResponse
{
    return getJson(route('admin.api.records.related.record', ['categories-with-accessory', $category, $attribute]));
}

it('returns the related record in the related resource detail shape', function () {
    $category = categoryWithAccessories('Lighting', ['Clip']);
    categoryWithAccessories('Garden', ['Hose']);

    relatedAccessory($category)
        ->assertOk()
        ->assertJsonPath('data.title', 'Clip')
        ->assertJsonPath('data.fields.name', 'Clip')
        ->assertJsonPath('data.labels.category', 'Lighting')
        ->assertJsonPath('data.abilities.view', true)
        ->assertJsonPath('meta.exists', true);
});

it('returns null when the parent has no related record', function () {
    relatedAccessory(categoryWithAccessories('Empty'))
        ->assertOk()
        ->assertJsonPath('data', null)
        ->assertJsonPath('meta.exists', false);
});

it('follows the relationship constraints, such as latestOfMany()', function () {
    $category = categoryWithAccessories('Lighting', ['Old', 'New']);

    relatedAccessory($category, 'newestAccessory')->assertJsonPath('data.fields.name', 'New');
});

it('hides a related record outside the related resource query, but reports that it exists', function () {
    $category = categoryWithAccessories('Lighting', ['Hidden']);

    relatedAccessory($category, 'newestAccessory')
        ->assertOk()
        ->assertJsonPath('data', null)
        ->assertJsonPath('meta.exists', true);
});

it('hides a related record the admin may not view', function () {
    $policy = new class extends OpenPolicy
    {
        public function view(): bool
        {
            return false;
        }
    };
    Gate::policy(Accessory::class, $policy::class);

    relatedAccessory(categoryWithAccessories('Lighting', ['Clip']))
        ->assertJsonPath('data', null)
        ->assertJsonPath('meta.exists', true);
});

it('refuses guests, admins who cannot view the parent, and unknown attributes', function () {
    $category = categoryWithAccessories('Lighting', ['Clip']);

    relatedAccessory($category, 'name')->assertNotFound();
    relatedAccessory($category, 'missing')->assertNotFound();
    getJson(route('admin.api.records.related', ['categories-with-accessory', $category, 'accessory']))->assertNotFound();

    actingAs(User::named('outsider'), 'admin');
    relatedAccessory($category)->assertForbidden();

    auth('admin')->logout();
    relatedAccessory($category)->assertUnauthorized();
});

it('refuses admins who may not list the related model', function () {
    $policy = new class extends OpenPolicy
    {
        public function viewAny(User $user): bool
        {
            return false;
        }
    };
    Gate::policy(Accessory::class, $policy::class);

    relatedAccessory(categoryWithAccessories('Lighting', ['Clip']))->assertForbidden();
});

it('shows on the detail page only, as a panel with the inverse BelongsTo field', function () {
    $category = categoryWithAccessories('Lighting', ['Clip']);

    $definition = collect(getJson(route('admin.api.resources.show', 'categories-with-accessory'))->json('data.fields'))->firstWhere('attribute', 'accessory');

    expect($definition['component'])->toBe('has-one')
        ->and($definition['meta'])->toBe(['panel' => true, 'resource' => 'accessories', 'inverse' => 'category'])
        ->and($definition['visibility'])->toBe(['index' => false, 'detail' => true, 'create' => false, 'update' => false]);

    getJson(route('admin.api.records.show', ['categories-with-accessory', $category]))
        ->assertJsonPath('data.fields.accessory', $category->getKey())
        ->assertJsonPath('data.labels.accessory', 'Lighting');

    expect(getJson(route('admin.api.records.index', 'categories-with-accessory'))->json('data.0.fields'))->not->toHaveKey('accessory');
});

it('is never written, exported, duplicated or audited', function () {
    actingAs(User::named('editor'), 'admin');
    $category = categoryWithAccessories('Lighting', ['Clip']);

    putJson(route('admin.api.records.update', ['categories-with-accessory', $category]), ['name' => 'Lights', 'accessory' => 999])->assertOk();

    $field = HasOne::make('Accessory');

    expect(Accessory::query()->value('category_id'))->toBe($category->getKey())
        ->and($field->isWritableOn(FieldContext::Update))->toBeFalse()
        ->and($field->isExportable())->toBeFalse()
        ->and($field->isDuplicable())->toBeFalse()
        ->and($field->isAuditable())->toBeFalse();
});

it('throws for a relationship that is not a HasOne', function () {
    HasOne::make('Products')->resource(AccessoryResource::class)->forResource(new CategoryWithAccessoryResource)->resolve(new Category);
})->throws(LogicException::class, 'The [products] method on '.Category::class.' must return a HasOne relationship.');

it('throws without a related resource', function () {
    HasOne::make('Accessory')->relatedResource();
})->throws(LogicException::class, 'needs ->resource(ExampleResource::class)');
