<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Condition;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\FieldConditions;
use WebtopUs\Admin\Tests\Fixtures\ConditionalProductResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Product::class, OpenPolicy::class);
    Admin::resources([ConditionalProductResource::class]);

    actingAs(User::named('editor'), 'admin');
});

function createConditionalProduct(array $attributes = []): Product
{
    return Product::query()->create(['name' => 'Lamp', 'in_stock' => true, 'price' => 25, 'status' => 'live', 'released_on' => '2026-01-10', ...$attributes]);
}

/**
 * @param  array<int, Field>  $fields
 */
function resourceWithFields(array $fields): Resource
{
    return new class($fields) extends Resource
    {
        /** @param array<int, Field> $declared */
        public function __construct(private array $declared) {}

        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return $this->declared;
        }
    };
}

it('sends each condition in the field definitions', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'conditional-products'))->assertOk()->json('data.fields'))->keyBy('attribute');

    expect($fields['name']['show_when'])->toBeNull()
        ->and($fields['price']['show_when'])->toBe(['attribute' => 'in_stock', 'operator' => 'equals', 'value' => true])
        ->and($fields['released_on']['show_when'])->toBe(['attribute' => 'status', 'operator' => 'equals', 'value' => 'live'])
        ->and($fields['description']['show_when'])->toBe(['attribute' => 'price', 'operator' => 'filled', 'value' => null])
        ->and($fields['available_at']['show_when'])->toBe(['not' => ['any' => [
            ['attribute' => 'status', 'operator' => 'equals', 'value' => 'draft'],
            ['attribute' => 'price', 'operator' => 'less_than', 'value' => 10],
        ]]]);
});

it('skips the rules of a hidden field and does not write it', function () {
    postJson(route('admin.api.records.store', 'conditional-products'), [
        'name' => 'Lamp',
        'in_stock' => false,
        'status' => 'draft',
        'price' => 50,
        'description' => 'Only with a price',
    ])->assertCreated();

    $product = Product::query()->sole();

    expect($product->getAttribute('price'))->toBeNull()
        ->and($product->getAttribute('description'))->toBeNull();
});

it('validates a field once its condition shows it', function () {
    postJson(route('admin.api.records.store', 'conditional-products'), ['name' => 'Lamp', 'in_stock' => true, 'status' => 'live'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price', 'released_on']);

    postJson(route('admin.api.records.store', 'conditional-products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'status' => 'live',
        'price' => 5,
        'released_on' => '2026-02-01',
        'description' => 'Bright',
        'available_at' => '2026-02-01T10:00',
    ])->assertCreated();

    $product = Product::query()->sole();

    expect($product->getAttribute('description'))->toBe('Bright')
        ->and($product->getAttribute('available_at'))->toBeNull();
});

it('keeps a hidden value unless the field clears it', function () {
    $product = createConditionalProduct();

    putJson(route('admin.api.records.update', ['conditional-products', $product]), [
        'name' => 'Lamp',
        'in_stock' => false,
        'status' => 'draft',
    ])->assertOk();

    $product->refresh();

    expect((float) $product->getAttribute('price'))->toBe(25.0)
        ->and($product->getAttribute('released_on'))->toBeNull();
});

it('reads a value the request does not send from the stored record', function () {
    $product = createConditionalProduct();

    putJson(route('admin.api.records.update', ['conditional-products', $product]), ['name' => 'Desk lamp'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price', 'released_on']);
});

it('leaves out hidden values on lists and pages, and names them', function () {
    $hiddenProduct = createConditionalProduct(['in_stock' => false, 'status' => 'draft', 'description' => 'Old text']);

    getJson(route('admin.api.records.show', ['conditional-products', $hiddenProduct]))
        ->assertOk()
        ->assertJsonPath('data.hidden', ['price', 'released_on', 'description', 'available_at'])
        ->assertJsonPath('data.fields.price', null)
        ->assertJsonPath('data.fields.description', null);

    getJson(route('admin.api.records.index', 'conditional-products'))
        ->assertOk()
        ->assertJsonPath('data.0.hidden', ['price', 'released_on', 'description', 'available_at'])
        ->assertJsonPath('data.0.fields.price', null);

    getJson(route('admin.api.records.edit', ['conditional-products', $hiddenProduct]))
        ->assertOk()
        ->assertJsonPath('data.fields.description', 'Old text');
});

it('refuses an inline edit of a value hidden for that record', function () {
    $product = createConditionalProduct(['price' => 5]);

    patchJson(route('admin.api.records.fields.update', ['conditional-products', $product, 'available_at']), ['available_at' => '2026-03-01T09:00'])
        ->assertNotFound();

    $product->update(['price' => 50]);

    patchJson(route('admin.api.records.fields.update', ['conditional-products', $product, 'available_at']), ['available_at' => '2026-03-01T09:00'])
        ->assertOk();

    expect($product->refresh()->getAttribute('available_at')?->format('Y-m-d H:i'))->toBe('2026-03-01 09:00');
});

it('compares values loosely, as a form sends them', function (Condition $condition, mixed $value, bool $passes) {
    expect($condition->passes(fn (): mixed => $value))->toBe($passes);
})->with([
    'true matches "1"' => [Condition::equals('a', true), '1', true],
    'true fails on null' => [Condition::equals('a', true), null, false],
    'false matches 0' => [Condition::equals('a', false), 0, true],
    'a number matches its text' => [Condition::equals('a', 5), '5.0', true],
    'text is compared exactly' => [Condition::equals('a', 'live'), 'Live', false],
    'a list contains the value' => [Condition::equals('a', 'red'), ['blue', 'red'], true],
    'a map never matches' => [Condition::equals('a', 'red'), ['type' => 'red'], false],
    'an enum is compared by value' => [Condition::equals('a', ProductStatus::Live), 'live', true],
    'one of a list' => [Condition::equals('a', ['draft', 'live']), 'draft', true],
    'not one of a list' => [Condition::notIn('a', ['draft', 'live']), 'archived', true],
    'filled refuses an empty list' => [Condition::filled('a'), [], false],
    'filled refuses false' => [Condition::filled('a'), false, false],
    'filled takes zero' => [Condition::filled('a'), 0, true],
    'blank takes an empty string' => [Condition::blank('a'), '', true],
    'greater than a number' => [Condition::greaterThan('a', 10), '10.5', true],
    'greater than refuses text' => [Condition::greaterThan('a', 10), 'many', false],
    'less than refuses null' => [Condition::lessThan('a', 10), null, false],
    'all needs every condition' => [Condition::all(Condition::filled('a'), Condition::equals('a', 'x')), 'y', false],
    'any needs one condition' => [Condition::any(Condition::equals('a', 'x'), Condition::equals('a', 'y')), 'y', true],
    'not turns the result over' => [Condition::not(Condition::equals('a', 'x')), 'y', true],
]);

it('compares a translatable field by its main language', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);

    $fields = [Text::make('Title')->translatable(), Text::make('Subtitle')->showWhenFilled('title')];

    expect(FieldConditions::hiddenAttributes($fields, fn (): array => ['hy' => 'Բարև']))->toBe(['subtitle'])
        ->and(FieldConditions::hiddenAttributes($fields, fn (): array => ['en' => 'Hello']))->toBe([]);
});

it('needs a value when a field name is given', function () {
    Text::make('Price')->showWhen('in_stock');
})->throws(InvalidArgumentException::class, 'showWhenFilled()');

it('refuses a value that is not a string, number, boolean or backed enum', function () {
    Condition::equals('status', null);
})->throws(InvalidArgumentException::class, 'Condition::filled() or blank()');

it('refuses conditions the form could not test', function (array $fields, string $message) {
    expect(fn () => resourceWithFields($fields)->flatFields())->toThrow(LogicException::class, $message);
})->with([
    'a missing field' => [[Text::make('Title')->showWhen('status', 'live')], 'no other field in fields() has that attribute'],
    'the field itself' => [[Text::make('Title')->showWhenFilled('title')], 'no other field in fields() has that attribute'],
    'a secret' => [[Secret::make('Token'), Text::make('Title')->showWhenFilled('token')], 'no value a condition can read'],
    'an inline editable field' => [[Text::make('Status')->inlineEditable(), Text::make('Title')->showWhenFilled('status')], 'cannot be edited inline'],
    'a field missing from the form' => [[Text::make('Status')->hideWhenUpdating(), Text::make('Title')->showWhenFilled('status')], 'must be on every form'],
    'a cycle' => [[Text::make('Title')->showWhenFilled('slug'), Text::make('Slug')->showWhenFilled('title')], 'depend on each other'],
]);

it('refuses a condition on a repeater sub-field', function () {
    Repeater::make('Faq')->fields([Text::make('Question'), Text::make('Answer')->showWhenFilled('question')]);
})->throws(LogicException::class, 'cannot have a showWhen() or hideWhen() condition');

it('reads a field hidden by its own condition as empty', function () {
    $fields = [
        Text::make('Type'),
        Text::make('Percent')->showWhen('type', 'percent'),
        Text::make('Amount')->showWhen('type', 'fixed'),
        Text::make('Reason')->showWhen(Condition::any(Condition::greaterThan('percent', 50), Condition::greaterThan('amount', 100))),
    ];

    $values = fn (array $values): Closure => fn (Field $field): mixed => $values[$field->attribute] ?? null;

    expect(FieldConditions::hiddenAttributes($fields, $values(['type' => 'percent', 'percent' => 60, 'amount' => 0])))->toBe(['amount'])
        ->and(FieldConditions::hiddenAttributes($fields, $values(['type' => 'fixed', 'percent' => 60, 'amount' => 50])))->toBe(['percent', 'reason']);
});
