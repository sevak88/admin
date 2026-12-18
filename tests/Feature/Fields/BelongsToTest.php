<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    actingAs(User::named('viewer'), 'admin');
});

afterEach(function () {
    Model::preventLazyLoading(false);
});

function category(string $name = 'Lighting', bool $isHidden = false): Category
{
    return Category::query()->create(['name' => $name, 'is_hidden' => $isHidden]);
}

function productIn(?Category $category): Product
{
    return Product::query()->create(['name' => 'Lamp', 'in_stock' => true, 'category_id' => $category?->getKey()]);
}

it('saves the foreign key and returns the label', function () {
    $category = category();

    postJson(route('admin.api.records.store', 'products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'category' => $category->getKey(),
    ])
        ->assertCreated()
        ->assertJsonPath('data.fields.category', $category->getKey())
        ->assertJsonPath('data.labels.category', 'Lighting');

    assertDatabaseHas('products', ['name' => 'Lamp', 'category_id' => $category->getKey()]);
});

it('clears the relationship', function () {
    $product = productIn(category());

    putJson(route('admin.api.records.update', ['products', $product]), [
        'name' => 'Lamp',
        'in_stock' => true,
        'category' => null,
    ])->assertOk();

    expect($product->refresh()->getAttribute('category_id'))->toBeNull();
});

it('rejects a missing record', function () {
    postJson(route('admin.api.records.store', 'products'), ['name' => 'Lamp', 'in_stock' => true, 'category' => 999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category' => 'The selected Category is invalid.']);
});

it('rejects a record outside the related resource query', function () {
    $hiddenCategory = category('Secret', isHidden: true);

    postJson(route('admin.api.records.store', 'products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'category' => $hiddenCategory->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('category');
});

it('rejects a value that is not a key', function () {
    postJson(route('admin.api.records.store', 'products'), ['name' => 'Lamp', 'in_stock' => true, 'category' => ['id' => 1]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
});

it('does not lazy load the relationship across a list', function () {
    productIn(category('One'));
    productIn(category('Two'));
    Model::preventLazyLoading();

    getJson(route('admin.api.records.index', 'products'))
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('cannot be sorted or searched as a column', function () {
    $field = BelongsTo::make('Category')->sortable()->searchable();

    expect($field->isSortable())->toBeFalse()
        ->and($field->isSearchable())->toBeFalse();
});

it('explains a missing related resource', function () {
    BelongsTo::make('Category')->relatedResource();
})->throws(LogicException::class, '->resource(ExampleResource::class)');

describe('options', function () {
    it('lists selectable records', function () {
        $category = category();

        getJson(route('admin.api.fields.options', ['products', 'category']))
            ->assertOk()
            ->assertExactJson([
                'data' => [['id' => $category->getKey(), 'title' => 'Lighting']],
                'meta' => ['has_more' => false],
            ]);
    });

    it('searches the related resource', function () {
        category('Lighting');
        category('Furniture');

        getJson(route('admin.api.fields.options', ['products', 'category', 'search' => 'Furn']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Furniture');
    });

    it('respects the related resource query', function () {
        category('Secret', isHidden: true);

        getJson(route('admin.api.fields.options', ['products', 'category']))->assertJsonCount(0, 'data');
    });

    it('returns 25 records and says when more exist', function () {
        foreach (range(1, 30) as $number) {
            category("Category {$number}");
        }

        getJson(route('admin.api.fields.options', ['products', 'category']))
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.has_more', true);
    });

    it('returns the next page without repeating records', function () {
        foreach (range(1, 30) as $number) {
            category("Category {$number}");
        }

        $firstPage = getJson(route('admin.api.fields.options', ['products', 'category']))->json('data');
        $secondPage = getJson(route('admin.api.fields.options', ['products', 'category', 'page' => 2]))
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.has_more', false)
            ->json('data');

        expect(collect([...$firstPage, ...$secondPage])->pluck('id')->unique())->toHaveCount(30);
    });

    it('pages through search results', function () {
        foreach (range(1, 27) as $number) {
            category("Lamp {$number}");
        }

        category('Chair');

        getJson(route('admin.api.fields.options', ['products', 'category', 'search' => 'Lamp', 'page' => 2]))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.has_more', false);
    });

    it('rejects an invalid page', function () {
        getJson(route('admin.api.fields.options', ['products', 'category', 'page' => 0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    });

    it('does not run a count query while paging', function () {
        category();
        DB::enableQueryLog();

        getJson(route('admin.api.fields.options', ['products', 'category']))->assertOk();

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'count(')))->toBeEmpty();
    });

    it('returns 404 for a field that is not a relationship', function () {
        getJson(route('admin.api.fields.options', ['products', 'name']))->assertNotFound();
    });

    it('returns 404 for an unknown field', function () {
        getJson(route('admin.api.fields.options', ['products', 'unknown']))->assertNotFound();
    });

    it('returns 403 when the user may not browse the related model', function () {
        actingAs(User::named('no-catalog'), 'admin');

        getJson(route('admin.api.fields.options', ['products', 'category']))->assertForbidden();
    });

    it('returns 401 for guests', function () {
        auth('admin')->logout();
        app('auth')->forgetGuards();

        getJson(route('admin.api.fields.options', ['products', 'category']))->assertUnauthorized();
    });
});
