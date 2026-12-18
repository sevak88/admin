<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Tests\Fixtures\CategorizedProductResource;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Admin::resources([CategorizedProductResource::class]);
    actingAs(User::named('viewer'), 'admin');
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

function makeCategory(string $name, bool $isHidden = false): Category
{
    return Category::query()->create(['name' => $name, 'is_hidden' => $isHidden]);
}

/**
 * @param  list<Category>  $categories
 */
function productWithCategories(array $categories = [], string $name = 'Lamp'): Product
{
    $product = Product::query()->create(['name' => $name, 'in_stock' => true]);
    $product->categories()->attach(array_map(fn (Category $category): int => $category->getKey(), $categories));

    return $product;
}

/**
 * @return list<int>
 */
function attachedCategoryIds(Product $product): array
{
    return $product->categories()->orderBy('categories.id')->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();
}

it('attaches the chosen records when creating', function () {
    $lighting = makeCategory('Lighting');
    $garden = makeCategory('Garden');

    $response = postJson(route('admin.api.records.store', 'categorized-products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'categories' => [$garden->getKey(), $lighting->getKey()],
    ])->assertCreated();

    $product = Product::query()->findOrFail($response->json('data.id'));

    expect(attachedCategoryIds($product))->toBe([$lighting->getKey(), $garden->getKey()])
        ->and($response->json('data.labels.categories'))->toBe([(string) $lighting->getKey() => 'Lighting', (string) $garden->getKey() => 'Garden']);
});

it('sends the related keys and titles on the edit form', function () {
    $lighting = makeCategory('Lighting');
    $product = productWithCategories([$lighting]);

    getJson(route('admin.api.records.edit', ['categorized-products', $product]))
        ->assertOk()
        ->assertJsonPath('data.fields.categories', [$lighting->getKey()])
        ->assertJsonPath('data.labels.categories', [(string) $lighting->getKey() => 'Lighting']);
});

it('replaces the attached records on update and detaches all with an empty list', function () {
    $lighting = makeCategory('Lighting');
    $garden = makeCategory('Garden');
    $product = productWithCategories([$lighting]);

    putJson(route('admin.api.records.update', ['categorized-products', $product]), ['name' => 'Lamp', 'in_stock' => true, 'categories' => [$garden->getKey()]])
        ->assertOk()
        ->assertJsonPath('data.fields.categories', [$garden->getKey()]);

    expect(attachedCategoryIds($product))->toBe([$garden->getKey()]);

    putJson(route('admin.api.records.update', ['categorized-products', $product]), ['name' => 'Lamp', 'in_stock' => true, 'categories' => []])->assertOk();

    expect(attachedCategoryIds($product))->toBe([]);
});

it('never shows or chooses related records outside the related resource scope', function () {
    $hidden = makeCategory('Hidden', isHidden: true);
    $visible = makeCategory('Visible');
    $product = productWithCategories([$hidden, $visible]);

    getJson(route('admin.api.records.show', ['categorized-products', $product]))
        ->assertJsonPath('data.fields.categories', [$visible->getKey()])
        ->assertJsonMissing(['Hidden']);

    postJson(route('admin.api.records.store', 'categorized-products'), ['name' => 'Desk', 'in_stock' => true, 'categories' => [$hidden->getKey()]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('categories');
});

it('keeps attached records outside the scope when saving, because nobody could see them', function () {
    $hidden = makeCategory('Hidden', isHidden: true);
    $visible = makeCategory('Visible');
    $other = makeCategory('Other');
    $product = productWithCategories([$hidden, $visible]);

    putJson(route('admin.api.records.update', ['categorized-products', $product]), ['name' => 'Lamp', 'in_stock' => true, 'categories' => [$other->getKey()]])->assertOk();

    expect(attachedCategoryIds($product))->toBe([$hidden->getKey(), $other->getKey()]);
});

it('refuses unknown keys, nested values, a single value and more than the host maximum', function (Closure $categories) {
    postJson(route('admin.api.records.store', 'categorized-products'), ['name' => 'Lamp', 'in_stock' => true, 'categories' => $categories()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('categories');
})->with([
    'unknown key' => [fn () => [999]],
    'nested value' => [fn () => [['id' => 1]]],
    'single value' => [fn () => makeCategory('Lighting')->getKey()],
    'more than the maximum' => [fn () => array_map(fn (int $index): int => makeCategory("Category {$index}")->getKey(), range(1, 4))],
]);

it('eager loads the scoped relationship on lists without a query per row', function () {
    $lighting = makeCategory('Lighting');
    makeCategory('Hidden', isHidden: true);

    productWithCategories([$lighting], 'Lamp');
    productWithCategories([$lighting], 'Desk');

    Model::preventLazyLoading();
    DB::enableQueryLog();

    $response = getJson(route('admin.api.records.index', 'categorized-products'))->assertOk();

    expect($response->json('data.0.fields.categories'))->toBe([$lighting->getKey()])
        ->and(count(DB::getQueryLog()))->toBeLessThan(8);
});

it('detaches the pivot rows when the record is deleted', function () {
    $product = productWithCategories([makeCategory('Lighting')]);

    deleteJson(route('admin.api.records.destroy', ['categorized-products', $product]))->assertNoContent();

    expect(DB::table('category_product')->count())->toBe(0);
});

it('loads its options through the options route', function () {
    makeCategory('Lighting');
    makeCategory('Hidden', isHidden: true);

    getJson(route('admin.api.fields.options', ['categorized-products', 'categories']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Lighting');
});

it('starts with no choices, cannot be sorted, searched or translated, and needs a related resource', function () {
    $field = BelongsToMany::make('Categories')->resource(CategoryResource::class)->sortable()->searchable();

    expect($field->toDefinition()['default'])->toBe([])
        ->and($field->component())->toBe('belongs-to-many')
        ->and($field->isSortable())->toBeFalse()
        ->and($field->isSearchable())->toBeFalse()
        ->and(fn () => $field->translatable())->toThrow(LogicException::class)
        ->and(fn () => BelongsToMany::make('Categories')->relatedResource())->toThrow(LogicException::class);
});

it('marks the field required only when its rules say so', function () {
    expect(BelongsToMany::make('Categories')->resource(CategoryResource::class)->rules(['required'])->isRequiredOn(FieldContext::Create))->toBeTrue();

    postJson(route('admin.api.records.store', 'categorized-products'), ['name' => 'Lamp', 'in_stock' => true, 'categories' => []])->assertCreated();
});
