<?php

use Illuminate\Database\Eloquent\Builder;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Filters\BooleanFilter;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Filters\SelectFilter;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\FilteredProductResource;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureCatalog();
    Admin::resources([FilteredProductResource::class]);
    FilteredProductResource::$extraFilters = [];
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    FilteredProductResource::$extraFilters = [];
});

function filteredProduct(string $name, array $attributes = []): Product
{
    return Product::query()->create(['name' => $name, 'in_stock' => false, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $filters
 * @return list<string>
 */
function filteredNames(array $filters, int $status = 200): array
{
    $response = getJson(route('admin.api.records.index', ['filtered-products', 'filters' => $filters]))->assertStatus($status);

    return collect($response->json('data'))->pluck('fields.name')->sort()->values()->all();
}

it('sends the filter definitions in order', function () {
    $filters = getJson(route('admin.api.resources.show', 'filtered-products'))->assertOk()->json('data.filters');

    expect(collect($filters)->pluck('component', 'key')->all())->toBe([
        'status' => 'select',
        'in_stock' => 'boolean',
        'price' => 'number-range',
        'released_on' => 'date-range',
        'category' => 'belongs-to',
        'price_band' => 'select',
        'secret' => 'boolean',
    ])->and($filters[0]['meta']['options'])->toBe([['value' => 'draft', 'label' => 'Draft'], ['value' => 'live', 'label' => 'Live']])
        ->and($filters[2]['meta']['step'])->toBe(0.01)
        ->and($filters[4]['meta']['resource'])->toBe('categories');
});

it('sends no filters for a resource without them', function () {
    getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.filters', []);
});

it('filters by a select option', function () {
    filteredProduct('Lamp', ['status' => 'live']);
    filteredProduct('Desk', ['status' => 'draft']);

    expect(filteredNames(['status' => 'live']))->toBe(['Lamp']);
});

it('filters by any of several options', function () {
    FilteredProductResource::$extraFilters = [SelectFilter::make('Name')->options(['Lamp' => 'Lamp', 'Desk' => 'Desk', 'Sofa' => 'Sofa'])->multiple()];
    filteredProduct('Lamp');
    filteredProduct('Desk');
    filteredProduct('Sofa');

    expect(filteredNames(['name' => ['Lamp', 'Sofa']]))->toBe(['Lamp', 'Sofa']);
});

it('filters by yes and no', function () {
    filteredProduct('Lamp', ['in_stock' => true]);
    filteredProduct('Desk', ['in_stock' => false]);

    expect(filteredNames(['in_stock' => '1']))->toBe(['Lamp'])
        ->and(filteredNames(['in_stock' => 'false']))->toBe(['Desk']);
});

it('filters by a number range with open ends', function () {
    filteredProduct('Cheap', ['price' => 5]);
    filteredProduct('Middle', ['price' => 50]);
    filteredProduct('Dear', ['price' => 500]);

    expect(filteredNames(['price' => ['min' => '10', 'max' => '100']]))->toBe(['Middle'])
        ->and(filteredNames(['price' => ['min' => '50']]))->toBe(['Dear', 'Middle'])
        ->and(filteredNames(['price' => ['max' => '5']]))->toBe(['Cheap']);
});

it('filters by a date range including both days', function () {
    filteredProduct('Early', ['released_on' => '2026-01-01']);
    filteredProduct('Middle', ['released_on' => '2026-02-15']);
    filteredProduct('Late', ['released_on' => '2026-03-31']);

    expect(filteredNames(['released_on' => ['from' => '2026-02-15', 'to' => '2026-03-31']]))->toBe(['Late', 'Middle'])
        ->and(filteredNames(['released_on' => ['to' => '2026-01-01']]))->toBe(['Early']);
});

it('filters by a related record', function () {
    $lighting = Category::query()->create(['name' => 'Lighting', 'is_hidden' => false]);
    $seating = Category::query()->create(['name' => 'Seating', 'is_hidden' => false]);
    filteredProduct('Lamp', ['category_id' => $lighting->getKey()]);
    filteredProduct('Sofa', ['category_id' => $seating->getKey()]);

    expect(filteredNames(['category' => (string) $lighting->getKey()]))->toBe(['Lamp']);
});

it('refuses a related record outside the related scope', function () {
    $hidden = Category::query()->create(['name' => 'Hidden', 'is_hidden' => true]);

    getJson(route('admin.api.records.index', ['filtered-products', 'filters' => ['category' => (string) $hidden->getKey()]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['filters.category']);
});

it('runs a custom query', function () {
    filteredProduct('Cheap', ['price' => 5]);
    filteredProduct('Middle', ['price' => 50]);
    filteredProduct('Dear', ['price' => 500]);

    expect(filteredNames(['price_band' => 'cheap']))->toBe(['Cheap'])
        ->and(filteredNames(['price_band' => 'premium']))->toBe(['Dear']);
});

it('runs a custom filter class', function () {
    FilteredProductResource::$extraFilters = [new class('Long Names', 'long_names') extends Filter
    {
        public function component(): string
        {
            return 'boolean';
        }

        public function rules(): array
        {
            return ['' => ['in:1']];
        }

        public function apply(Builder $query, mixed $value): Builder
        {
            return $query->whereRaw('length(name) > 4');
        }
    }];
    filteredProduct('Lamp');
    filteredProduct('Bookcase');

    expect(filteredNames(['long_names' => '1']))->toBe(['Bookcase']);
});

it('combines filters with search', function () {
    filteredProduct('Lamp', ['status' => 'live', 'in_stock' => true]);
    filteredProduct('Lantern', ['status' => 'live', 'in_stock' => false]);
    filteredProduct('Desk', ['status' => 'draft', 'in_stock' => true]);

    expect(filteredNames(['status' => 'live', 'in_stock' => '1']))->toBe(['Lamp']);
});

it('keeps an or condition in a custom query inside the filter', function () {
    FilteredProductResource::$extraFilters = [
        BooleanFilter::make('Named', 'named')->query(fn (Builder $query) => $query->where('name', 'Lamp')->orWhere('name', 'Desk')),
    ];
    filteredProduct('Lamp', ['status' => 'live']);
    filteredProduct('Desk', ['status' => 'draft']);

    expect(filteredNames(['named' => '1', 'status' => 'live']))->toBe(['Lamp']);
});

it('describes active filters for the chips', function () {
    $category = Category::query()->create(['name' => 'Lighting', 'is_hidden' => false]);

    getJson(route('admin.api.records.index', ['filtered-products', 'filters' => [
        'status' => 'live',
        'in_stock' => '0',
        'price' => ['min' => '10'],
        'category' => (string) $category->getKey(),
    ]]))
        ->assertOk()
        ->assertJsonPath('filters.status', ['value' => 'live', 'label' => 'Live'])
        ->assertJsonPath('filters.in_stock.label', 'No')
        ->assertJsonPath('filters.price.label', 'At least 10')
        ->assertJsonPath('filters.category.label', 'Lighting');
});

it('sends an empty object without active filters', function () {
    expect(getJson(route('admin.api.records.index', 'filtered-products'))->assertOk()->getContent())->toContain('"filters":{}');
});

it('ignores empty values', function () {
    filteredProduct('Lamp');
    filteredProduct('Desk');

    expect(filteredNames(['status' => '', 'price' => ['min' => '', 'max' => '']]))->toBe(['Desk', 'Lamp']);
});

it('applies a default until the filter is sent empty', function () {
    FilteredProductResource::$extraFilters = [SelectFilter::make('Name')->options(['Lamp' => 'Lamp', 'Desk' => 'Desk'])->default('Lamp')];
    filteredProduct('Lamp');
    filteredProduct('Desk');

    expect(filteredNames([]))->toBe(['Lamp'])
        ->and(filteredNames(['name' => '']))->toBe(['Desk', 'Lamp']);
});

it('refuses a value outside the options', function (array $filters, string $key) {
    getJson(route('admin.api.records.index', ['filtered-products', 'filters' => $filters]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$key]);
})->with([
    'select' => [['status' => 'gone'], 'filters.status'],
    'select list' => [['status' => ['live']], 'filters.status'],
    'boolean' => [['in_stock' => 'maybe'], 'filters.in_stock'],
    'number' => [['price' => ['min' => 'ten']], 'filters.price.min'],
    'range key' => [['price' => ['least' => '1']], 'filters.price'],
    'date' => [['released_on' => ['from' => '01/02/2026']], 'filters.released_on.from'],
]);

it('refuses an unknown filter', function () {
    getJson(route('admin.api.records.index', ['filtered-products', 'filters' => ['draft_token' => 'x']]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['filters']);
});

it('refuses filters on a resource without them', function () {
    getJson(route('admin.api.records.index', ['posts', 'filters' => ['title' => 'x']]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['filters']);
});

it('hides a filter from admins its callback refuses', function () {
    actingAs(User::named('viewer'), 'admin');

    $keys = collect(getJson(route('admin.api.resources.show', 'filtered-products'))->json('data.filters'))->pluck('key');

    expect($keys)->not->toContain('secret');

    getJson(route('admin.api.records.index', ['filtered-products', 'filters' => ['secret' => '1']]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['filters']);
});

it('refuses two filters with one key', function () {
    $this->withoutExceptionHandling();
    FilteredProductResource::$extraFilters = [SelectFilter::make('Status')];

    getJson(route('admin.api.resources.show', 'filtered-products'));
})->throws(LogicException::class, 'two filters with the key [status]');

it('refuses a key that cannot be used in a URL', function () {
    SelectFilter::make('Price (EUR)', 'price-eur');
})->throws(InvalidArgumentException::class);

it('lists the options of a relationship filter within the related scope', function () {
    Category::query()->create(['name' => 'Lighting', 'is_hidden' => false]);
    Category::query()->create(['name' => 'Hidden', 'is_hidden' => true]);

    getJson(route('admin.api.filters.options', ['filtered-products', 'category']))
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Lighting')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.has_more', false);
});

it('returns 404 for options of a filter that is not a relationship', function (string $filter) {
    getJson(route('admin.api.filters.options', ['filtered-products', $filter]))->assertNotFound();
})->with(['status', 'missing']);

it('returns 403 for options without viewAny on the resource', function () {
    actingAs(User::named('outsider'), 'admin');

    getJson(route('admin.api.filters.options', ['filtered-products', 'category']))->assertForbidden();
});
