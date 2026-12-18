<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Crew;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ScopedCrewResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Gate::policy(Crew::class, OpenPolicy::class);
    Admin::resources([ScopedCrewResource::class]);
    actingAs(User::named('editor'), 'admin');

    $this->old = Category::query()->create(['name' => 'Old']);
    $this->current = Category::query()->create(['name' => 'Current']);
    $this->crew = Crew::query()->create(['name' => 'Crew']);
});

function acceptsCategory(BelongsTo $field, Category $category, ?Product $product): bool
{
    return validator(['category' => $category->getKey()], $field->validationRules($product === null ? FieldContext::Create : FieldContext::Update, $product))->passes();
}

it('keeps attached records that left the scope, and still adds offered ones', function () {
    $this->crew->labels()->attach($this->old);
    $this->crew->categories()->attach($this->old, ['quantity' => 4]);

    putJson(route('admin.api.records.update', ['scoped-crews', $this->crew]), [
        'name' => 'Renamed',
        'labels' => [$this->old->getKey(), $this->current->getKey()],
        'categories' => [['id' => $this->old->getKey(), 'pivot' => ['quantity' => 5]], ['id' => $this->current->getKey(), 'pivot' => ['quantity' => 1]]],
    ])->assertOk()
        ->assertJsonPath('data.fields.name', 'Renamed')
        ->assertJsonPath('data.fields.labels', [$this->old->getKey(), $this->current->getKey()])
        ->assertJsonPath('data.fields.categories.0.pivot.quantity', 5);
});

it('refuses a record outside the scope that another record holds, and on a create form', function () {
    Crew::query()->create(['name' => 'Other'])->labels()->attach($this->old);

    putJson(route('admin.api.records.update', ['scoped-crews', $this->crew]), ['name' => 'Crew', 'labels' => [$this->old->getKey()]])
        ->assertUnprocessable()->assertJsonValidationErrors('labels');

    postJson(route('admin.api.records.store', 'scoped-crews'), ['name' => 'New', 'labels' => [$this->old->getKey()]])
        ->assertUnprocessable()->assertJsonValidationErrors('labels');
});

it('does not accept a detached record again', function () {
    $this->crew->labels()->attach($this->old);

    putJson(route('admin.api.records.update', ['scoped-crews', $this->crew]), ['name' => 'Crew', 'labels' => []])->assertOk();
    putJson(route('admin.api.records.update', ['scoped-crews', $this->crew]), ['name' => 'Crew', 'labels' => [$this->old->getKey()]])->assertUnprocessable();
});

it('never accepts a held record outside the related resource query', function () {
    $this->old->update(['is_hidden' => true]);
    $this->crew->labels()->attach($this->old);

    putJson(route('admin.api.records.update', ['scoped-crews', $this->crew]), ['name' => 'Crew', 'labels' => [$this->old->getKey()]])->assertUnprocessable();
});

it('offers only records inside the scope', function () {
    $this->crew->labels()->attach($this->old);

    expect(getJson(route('admin.api.fields.options', ['scoped-crews', 'labels']))->json('data.*.title'))->toBe(['Current']);
});

it('keeps the stored record of a BelongsTo field that left the scope', function () {
    $holding = Product::query()->create(['name' => 'Lamp', 'in_stock' => true, 'category_id' => $this->old->getKey()]);
    $empty = Product::query()->create(['name' => 'Desk', 'in_stock' => true]);
    $field = fn (): BelongsTo => ScopedCrewResource::categoryField();

    expect(acceptsCategory($field(), $this->old, $holding))->toBeTrue()
        ->and(acceptsCategory($field(), $this->current, $holding))->toBeTrue()
        ->and(acceptsCategory($field(), $this->old, $empty))->toBeFalse()
        ->and(acceptsCategory($field(), $this->old, null))->toBeFalse()
        ->and(acceptsCategory($field(), $this->current, $empty))->toBeTrue();

    $this->old->update(['is_hidden' => true]);

    expect(acceptsCategory($field(), $this->old, $holding))->toBeFalse();
});

it('stays strict for a field that depends on others', function () {
    $product = Product::query()->create(['name' => 'Lamp', 'in_stock' => true, 'category_id' => $this->old->getKey()]);

    expect(acceptsCategory(ScopedCrewResource::categoryField()->dependsOn('name', fn () => null), $this->old, $product))->toBeFalse();
});

it('accepts anything in the related query without a scope', function () {
    $field = BelongsToMany::make('Labels')->resource(CategoryResource::class);

    expect(validator(['labels' => [$this->old->getKey(), $this->current->getKey()]], $field->validationRules(FieldContext::Update, $this->crew))->passes())->toBeTrue();
});

it('combines several scopes, and each of them binds', function () {
    $field = ScopedCrewResource::categoryField()->scopeOptions(fn ($query) => $query->where('name', 'like', 'C%')->orWhere('name', 'like', 'O%'));
    $product = Product::query()->create(['name' => 'Desk', 'in_stock' => true]);

    expect(acceptsCategory($field, $this->current, $product))->toBeTrue()
        ->and(acceptsCategory($field, $this->old, $product))->toBeFalse();
});
