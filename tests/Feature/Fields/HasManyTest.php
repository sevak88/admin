<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Tests\Fixtures\Accessory;
use WebtopUs\Admin\Tests\Fixtures\AccessoryResource;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryWithProductsResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductResource;
use WebtopUs\Admin\Tests\Fixtures\StockedProductResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Admin::resources([CategoryWithProductsResource::class, StockedProductResource::class]);
    actingAs(User::named('viewer'), 'admin');
});

function categoryWithProducts(string $name, array $productNames, bool $inStock = true): Category
{
    $category = Category::query()->create(['name' => $name]);

    foreach ($productNames as $productName) {
        Product::query()->create(['name' => $productName, 'in_stock' => $inStock, 'category_id' => $category->getKey()]);
    }

    return $category;
}

function relatedProducts(Category $category, array $query = []): TestResponse
{
    return getJson(route('admin.api.records.related', ['categories-with-products', $category, 'products', ...$query]));
}

it('lists only the parent\'s related records, newest first, a page at a time', function () {
    $lighting = categoryWithProducts('Lighting', ['Lamp', 'Bulb', 'Shade']);
    categoryWithProducts('Garden', ['Hose']);

    relatedProducts($lighting)
        ->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('data.0.fields.name', 'Shade')
        ->assertJsonPath('data.1.fields.name', 'Bulb');

    relatedProducts($lighting, ['page' => 2])->assertJsonPath('data.0.fields.name', 'Lamp');
});

it('reads through the related resource scope', function () {
    $lighting = categoryWithProducts('Lighting', ['Lamp']);
    Product::query()->create(['name' => 'Sold out lamp', 'in_stock' => false, 'category_id' => $lighting->getKey()]);

    relatedProducts($lighting)->assertJsonPath('meta.total', 1)->assertJsonMissing(['Sold out lamp']);
});

it('searches the related resource\'s searchable fields', function () {
    $lighting = categoryWithProducts('Lighting', ['Desk lamp', 'Bulb']);
    categoryWithProducts('Garden', ['Garden lamp']);

    relatedProducts($lighting, ['search' => 'lamp'])
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.fields.name', 'Desk lamp');
});

it('sends each related record in the related resource\'s list shape, with its abilities', function () {
    $lighting = categoryWithProducts('Lighting', ['Lamp']);

    relatedProducts($lighting)
        ->assertJsonStructure(['data' => [['id', 'title', 'fields', 'labels', 'abilities' => ['view', 'update', 'delete']]], 'meta' => ['current_page', 'last_page', 'total']])
        ->assertJsonMissingPath('data.0.fields.description');
});

it('needs view on the parent and viewAny on the related model', function () {
    $lighting = categoryWithProducts('Lighting', ['Lamp']);

    actingAs(User::named('no-catalog'), 'admin');

    relatedProducts($lighting)->assertForbidden();
});

it('returns 404 for attributes that are not a HasMany field', function () {
    $lighting = categoryWithProducts('Lighting', []);

    getJson(route('admin.api.records.related', ['categories-with-products', $lighting, 'name']))->assertNotFound();
    getJson(route('admin.api.records.related', ['categories-with-products', $lighting, 'missing']))->assertNotFound();
});

it('is only shown on the detail page and is never written', function () {
    $field = HasMany::make('Products')->resource(ProductResource::class);

    expect($field->isVisibleOn(FieldContext::Detail))->toBeTrue()
        ->and($field->isVisibleOn(FieldContext::Index))->toBeFalse()
        ->and($field->isVisibleOn(FieldContext::Create))->toBeFalse()
        ->and($field->isVisibleOn(FieldContext::Update))->toBeFalse()
        ->and($field->isWritableOn(FieldContext::Update))->toBeFalse()
        ->and(fn () => $field->translatable())->toThrow(LogicException::class);

    $lighting = categoryWithProducts('Lighting', ['Lamp']);

    putJson(route('admin.api.records.update', ['categories-with-products', $lighting]), ['name' => 'Lights', 'products' => []])->assertOk();

    expect(Product::query()->where('category_id', $lighting->getKey())->count())->toBe(1);
});

it('sends the parent key and title, and names the related BelongsTo field for the create button', function () {
    $lighting = categoryWithProducts('Lighting', []);

    getJson(route('admin.api.records.show', ['categories-with-products', $lighting]))
        ->assertJsonPath('data.fields.products', $lighting->getKey())
        ->assertJsonPath('data.labels.products', 'Lighting');

    getJson(route('admin.api.resources.show', 'categories-with-products'))
        ->assertJsonPath('data.fields.1.component', 'has-many')
        ->assertJsonPath('data.fields.1.meta.panel', true)
        ->assertJsonPath('data.fields.1.meta.resource', 'stocked-products')
        ->assertJsonPath('data.fields.1.meta.inverse', 'category');
});

it('never loads the related records with the parent list', function () {
    categoryWithProducts('Lighting', ['Lamp', 'Bulb']);

    DB::enableQueryLog();

    getJson(route('admin.api.records.index', 'categories-with-products'))->assertOk()->assertJsonMissingPath('data.0.fields.products');

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '"products"')))->toBeEmpty();
});

it('refuses page sizes outside the related list limit', function (int $perPage) {
    HasMany::make('Products')->perPage($perPage);
})->throws(InvalidArgumentException::class)->with([0, 101]);

describe('attaching and detaching', function () {
    beforeEach(function () {
        Gate::policy(Accessory::class, OpenPolicy::class);
        Admin::resources([AccessoryResource::class]);
    });

    it('offers related records from other parents or none, saying which parent they move from', function () {
        $lighting = categoryWithProducts('Lighting', ['Lamp']);
        categoryWithProducts('Garden', ['Hose']);
        Product::query()->create(['name' => 'Loose', 'in_stock' => true]);
        Product::query()->create(['name' => 'Sold out', 'in_stock' => false]);

        $titles = getJson(route('admin.api.records.related.attachable', ['categories-with-products', $lighting, 'products']))
            ->assertOk()
            ->json('data.*.title');

        expect($titles)->toEqualCanonicalizing(['Loose', 'Hose (moves from Garden)']);

        expect(getJson(route('admin.api.records.related.attachable', ['categories-with-products', $lighting, 'products', 'search' => 'Hose']))->json('data.0.record_title'))->toBe('Hose');
    });

    it('moves an existing record to this parent', function () {
        $lighting = categoryWithProducts('Lighting', []);
        $garden = categoryWithProducts('Garden', ['Hose']);
        $hose = Product::query()->where('name', 'Hose')->firstOrFail();

        postJson(route('admin.api.records.related.attach', ['categories-with-products', $lighting, 'products']), ['key' => $hose->getKey()])
            ->assertNoContent();

        expect($hose->refresh()->getAttribute('category_id'))->toBe($lighting->getKey())
            ->and($garden->products()->count())->toBe(0);
    });

    it('refuses records outside the related scope and unknown keys', function (Closure $key) {
        $lighting = categoryWithProducts('Lighting', []);

        postJson(route('admin.api.records.related.attach', ['categories-with-products', $lighting, 'products']), ['key' => $key()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('key');
    })->with([
        'out of scope' => [fn () => Product::query()->create(['name' => 'Sold out', 'in_stock' => false])->getKey()],
        'unknown' => [fn () => 999],
    ]);

    it('removes a record from this parent when the foreign key allows null', function () {
        $lighting = categoryWithProducts('Lighting', ['Lamp']);
        $lamp = Product::query()->where('name', 'Lamp')->firstOrFail();

        deleteJson(route('admin.api.records.related.detach', ['categories-with-products', $lighting, 'products', $lamp->getKey()]))
            ->assertNoContent();

        expect($lamp->refresh()->getAttribute('category_id'))->toBeNull();
    });

    it('refuses to remove a record whose foreign key cannot be null', function () {
        $lighting = Category::query()->create(['name' => 'Lighting']);
        $cable = Accessory::query()->create(['name' => 'Cable', 'category_id' => $lighting->getKey()]);

        deleteJson(route('admin.api.records.related.detach', ['categories-with-products', $lighting, 'accessories', $cable->getKey()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['key' => 'Every accessory needs a']);

        expect($cable->refresh()->getAttribute('category_id'))->toBe($lighting->getKey());
    });

    it('only removes records of this parent', function () {
        $lighting = categoryWithProducts('Lighting', []);
        categoryWithProducts('Garden', ['Hose']);
        $hose = Product::query()->where('name', 'Hose')->firstOrFail();

        deleteJson(route('admin.api.records.related.detach', ['categories-with-products', $lighting, 'products', $hose->getKey()]))->assertNotFound();

        expect($hose->refresh()->getAttribute('category_id'))->not->toBeNull();
    });

    it('needs update on the related record', function () {
        $lighting = categoryWithProducts('Lighting', ['Lamp']);
        $loose = Product::query()->create(['name' => 'Loose', 'in_stock' => true]);
        $lamp = Product::query()->where('name', 'Lamp')->firstOrFail();

        Gate::before(fn ($user, string $ability, array $arguments): ?bool => $ability === 'update' && ($arguments[0] ?? null) instanceof Product ? false : null);

        postJson(route('admin.api.records.related.attach', ['categories-with-products', $lighting, 'products']), ['key' => $loose->getKey()])->assertForbidden();
        deleteJson(route('admin.api.records.related.detach', ['categories-with-products', $lighting, 'products', $lamp->getKey()]))->assertForbidden();

        expect($loose->refresh()->getAttribute('category_id'))->toBeNull();
    });

    it('returns 404 unless the field opts in', function () {
        $category = Category::query()->create(['name' => 'Lighting']);

        Admin::resources([CategoryWithProductsResource::class]);
        $field = HasMany::make('Products')->resource(StockedProductResource::class);

        expect($field->isAttachable())->toBeFalse()
            ->and($field->isDetachable())->toBeFalse()
            ->and($field->attachable()->detachable()->isDetachable())->toBeTrue();

        getJson(route('admin.api.records.related.attachable', ['categories-with-products', $category, 'name']))->assertNotFound();
    });

    it('tells the frontend which actions the list offers', function () {
        getJson(route('admin.api.resources.show', 'categories-with-products'))
            ->assertJsonPath('data.fields.1.meta.attachable', true)
            ->assertJsonPath('data.fields.1.meta.detachable', true);
    });
});
