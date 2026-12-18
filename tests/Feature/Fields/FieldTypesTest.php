<?php

use Illuminate\Support\Facades\Validator;
use WebtopUs\Admin\Fields\Color;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Textarea;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;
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

function createProduct(array $attributes = []): Product
{
    return Product::query()->create(['name' => 'Lamp', 'in_stock' => true, ...$attributes]);
}

it('saves and returns every field type', function () {
    $response = postJson(route('admin.api.records.store', 'products'), [
        'name' => 'Lamp',
        'description' => "Line one\nLine two",
        'price' => 19.99,
        'in_stock' => true,
        'status' => 'live',
        'released_on' => '2026-03-14',
        'available_at' => '2026-03-14T09:30',
    ])->assertCreated();

    $response->assertJsonPath('data.fields.description', "Line one\nLine two")
        ->assertJsonPath('data.fields.in_stock', true)
        ->assertJsonPath('data.fields.status', 'live')
        ->assertJsonPath('data.fields.released_on', '2026-03-14')
        ->assertJsonPath('data.fields.available_at', '2026-03-14T09:30');

    expect((float) $response->json('data.fields.price'))->toBe(19.99);

    assertDatabaseHas('products', ['available_at' => '2026-03-14 09:30:00', 'status' => 'live']);
});

it('rejects values of the wrong type even when the host sets no rules', function (string $attribute, mixed $value) {
    postJson(route('admin.api.records.store', 'products'), ['name' => 'Lamp', 'in_stock' => true, $attribute => $value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($attribute);
})->with([
    'number as text' => ['price', 'cheap'],
    'number below min' => ['price', -1],
    'number above max' => ['price', 1001],
    'boolean as text' => ['in_stock', 'maybe'],
    'select outside options' => ['status', 'deleted'],
    'date as text' => ['released_on', 'soon'],
    'datetime as text' => ['available_at', 'later'],
]);

it('allows empty optional values', function (string $attribute) {
    postJson(route('admin.api.records.store', 'products'), ['name' => 'Lamp', 'in_stock' => true, $attribute => null])
        ->assertCreated();
})->with(['price', 'status', 'released_on', 'available_at', 'category']);

it('keeps a required field required on a typed field', function () {
    $field = Select::make('Status')->options(['a' => 'A'])->rules(['required']);

    expect($field->rulesFor(FieldContext::Create))->not->toContain('nullable');
});

it('checks required before the type rules, so an empty value reports that it is missing', function () {
    $field = Number::make('Price')->rules(['numeric', 'required', 'max:100']);

    expect($field->rulesFor(FieldContext::Create))->toBe(['required', 'numeric', 'numeric', 'max:100']);
});

it('sends select options as an ordered list', function () {
    $field = Select::make('Size')->options(fn (): array => [2 => 'Two', 1 => 'One']);

    expect($field->meta()['options'])->toBe([
        ['value' => 2, 'label' => 'Two', 'description' => null, 'color' => null],
        ['value' => 1, 'label' => 'One', 'description' => null, 'color' => null],
    ]);
});

it('returns a backed enum as its value', function () {
    $product = createProduct(['status' => ProductStatus::Live]);

    getJson(route('admin.api.records.show', ['products', $product]))
        ->assertOk()
        ->assertJsonPath('data.fields.status', 'live');
});

it('starts boolean fields false on the create form', function () {
    $response = getJson(route('admin.api.resources.show', 'products'))->assertOk();

    expect(collect($response->json('data.fields'))->firstWhere('attribute', 'in_stock')['default'])->toBeFalse();
});

it('saves an unticked boolean as false', function () {
    postJson(route('admin.api.records.store', 'products'), ['name' => 'Lamp', 'in_stock' => false])->assertCreated();

    assertDatabaseHas('products', ['name' => 'Lamp', 'in_stock' => false]);
});

it('hides textarea fields from the list by default', function () {
    createProduct(['description' => 'Long text']);

    getJson(route('admin.api.records.index', 'products'))
        ->assertOk()
        ->assertJsonMissingPath('data.0.fields.description');
});

it('sends textarea rows to the frontend', function () {
    expect(Textarea::make('Notes')->rows(3)->meta())->toBe(['rows' => 3]);
});

it('sends number limits to the frontend', function () {
    $response = getJson(route('admin.api.resources.show', 'products'));

    expect(collect($response->json('data.fields'))->firstWhere('attribute', 'price')['meta'])
        ->toBe(['min' => 0, 'max' => 1000, 'step' => 0.01]);
});

it('clears a date on update', function () {
    $product = createProduct(['released_on' => '2026-01-01']);

    putJson(route('admin.api.records.update', ['products', $product]), [
        'name' => 'Lamp',
        'in_stock' => true,
        'released_on' => null,
    ])->assertOk();

    expect($product->refresh()->getAttribute('released_on'))->toBeNull();
});

it('accepts a hex colour and rejects anything else', function (mixed $value, bool $isValid) {
    $validator = Validator::make(
        ['color' => $value],
        ['color' => Color::make('Color')->rulesFor(FieldContext::Create)],
    );

    expect($validator->passes())->toBe($isValid);
})->with([
    'lowercase' => ['#2450c9', true],
    'uppercase' => ['#2450C9', true],
    'empty' => [null, true],
    'no hash' => ['2450c9', false],
    'short form' => ['#fff', false],
    'colour name' => ['red', false],
    'injected CSS' => ['#2450c9; background: url(x)', false],
]);

it('tells the frontend where a field is required', function () {
    $alwaysRequired = Textarea::make('Notes')->rules(['required', 'string'])->toDefinition();
    $requiredOnCreate = Textarea::make('Notes')->creationRules(['required'])->toDefinition();
    $fromClosure = Textarea::make('Notes')->rules(fn (?Product $record): array => $record === null ? ['required'] : [])->toDefinition();
    $optional = Textarea::make('Notes')->rules(['nullable', 'string'])->toDefinition();

    expect($alwaysRequired['required'])->toBe(['create' => true, 'update' => true])
        ->and($requiredOnCreate['required'])->toBe(['create' => true, 'update' => false])
        ->and($fromClosure['required'])->toBe(['create' => true, 'update' => true])
        ->and($optional['required'])->toBe(['create' => false, 'update' => false]);
});

it('sends the required flags in the resource definition', function () {
    getJson(route('admin.api.resources.show', 'products'))
        ->assertOk()
        ->assertJsonPath('data.fields.0.attribute', 'name')
        ->assertJsonPath('data.fields.0.required', ['create' => true, 'update' => true])
        ->assertJsonPath('data.fields.1.required', ['create' => false, 'update' => false]);
});
