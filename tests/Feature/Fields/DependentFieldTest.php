<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\FieldDependencies;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\DependentProductResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Product::class, OpenPolicy::class);
    Gate::policy(Category::class, OpenPolicy::class);
    Admin::resources([DependentProductResource::class]);

    actingAs(User::named('editor'), 'admin');
});

/**
 * @param  array<int, Field>  $fields
 */
function resourceDependingOn(array $fields): Resource
{
    return new class($fields) extends Resource
    {
        /** @param array<int, Field> $declared */
        public function __construct(private readonly array $declared) {}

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

function refreshField(string $attribute, array $values, ?Product $record = null): TestResponse
{
    return postJson(route('admin.api.fields.refresh', ['dependent-products', $attribute]), [
        'values' => $values,
        ...($record !== null ? ['record' => (string) $record->getKey()] : []),
    ]);
}

it('names the fields each field depends on in its definition', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'dependent-products'))->assertOk()->json('data.fields'))->keyBy('attribute');

    expect($fields['name']['depends_on'])->toBe([])
        ->and($fields['status']['depends_on'])->toBe(['in_stock'])
        ->and($fields['category']['depends_on'])->toBe(['description']);
});

it('sends the definition its callback makes for the values on the form', function () {
    refreshField('status', ['in_stock' => false])
        ->assertOk()
        ->assertJsonPath('data.attribute', 'status')
        ->assertJsonPath('data.meta.options', [['value' => 'draft', 'label' => 'Draft', 'description' => null, 'color' => null]])
        ->assertJsonPath('data.help', 'Products out of stock stay drafts.');

    refreshField('status', ['in_stock' => true])
        ->assertOk()
        ->assertJsonCount(2, 'data.meta.options')
        ->assertJsonPath('data.help', null);
});

it('reads a value the refresh does not send from the record being edited', function () {
    $product = Product::query()->create(['name' => 'Lamp', 'in_stock' => false]);

    refreshField('status', [], $product)->assertOk()->assertJsonCount(1, 'data.meta.options');

    $product->update(['in_stock' => true]);

    refreshField('status', [], $product)->assertOk()->assertJsonCount(2, 'data.meta.options');
});

it('refuses refreshing a field without dependencies, and admins who cannot write', function () {
    refreshField('name', [])->assertNotFound();

    actingAs(User::named('outsider'), 'admin');

    refreshField('status', ['in_stock' => true])->assertForbidden();
});

it('validates with the options its callback leaves', function () {
    postJson(route('admin.api.records.store', 'dependent-products'), ['name' => 'Lamp', 'in_stock' => false, 'status' => 'live'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    postJson(route('admin.api.records.store', 'dependent-products'), ['name' => 'Lamp', 'in_stock' => true, 'status' => 'live'])
        ->assertCreated();

    $product = Product::query()->sole();

    putJson(route('admin.api.records.update', ['dependent-products', $product]), ['name' => 'Lamp', 'in_stock' => false, 'status' => 'live'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});

it('narrows relationship options with the values sent from the form', function () {
    Category::query()->create(['name' => 'Garden lamps']);
    Category::query()->create(['name' => 'Kitchen']);
    Category::query()->create(['name' => 'Hidden lamps', 'is_hidden' => true]);

    $titles = fn (array $params): array => array_column(
        getJson(route('admin.api.fields.options', ['dependent-products', 'category', ...$params]))->assertOk()->json('data'),
        'title',
    );

    expect($titles([]))->toEqualCanonicalizing(['Garden lamps', 'Kitchen'])
        ->and($titles(['depends' => json_encode(['description' => 'lamp'])]))->toBe(['Garden lamps'])
        ->and($titles(['depends' => json_encode(['description' => 'lamp', 'name' => 'ignored'])]))->toBe(['Garden lamps']);

    getJson(route('admin.api.fields.options', ['dependent-products', 'category', 'depends' => 'not json']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('depends');
});

it('refuses relationship values outside the narrowed options when saving', function () {
    $garden = Category::query()->create(['name' => 'Garden lamps']);
    $kitchen = Category::query()->create(['name' => 'Kitchen']);

    postJson(route('admin.api.records.store', 'dependent-products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'description' => 'lamp',
        'category' => $kitchen->getKey(),
        'categories' => [$garden->getKey(), $kitchen->getKey()],
    ])->assertUnprocessable()->assertJsonValidationErrors(['category', 'categories']);

    postJson(route('admin.api.records.store', 'dependent-products'), [
        'name' => 'Lamp',
        'in_stock' => true,
        'description' => 'lamp',
        'category' => $garden->getKey(),
        'categories' => [$garden->getKey()],
    ])->assertCreated();

    expect(Product::query()->sole()->categories()->pluck('name')->all())->toBe(['Garden lamps']);
});

it('passes the main language of a translatable field', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);

    $received = null;
    $title = Text::make('Title')->translatable();
    $subtitle = Text::make('Subtitle')->dependsOn('title', function (Text $field, array $values) use (&$received): void {
        $received = $values;
    });

    FieldDependencies::apply([$subtitle], [$title, $subtitle], fn (): array => ['en' => 'Hello', 'hy' => 'Բարև']);

    expect($received)->toBe(['title' => 'Hello']);
});

it('refuses dependencies the form could not send', function (array $fields, string $message) {
    expect(fn () => resourceDependingOn($fields)->flatFields())->toThrow(LogicException::class, $message);
})->with([
    'a missing field' => [[Text::make('Title')->dependsOn('status', fn () => null)], 'no other field in fields() has that attribute'],
    'the field itself' => [[Text::make('Title')->dependsOn('title', fn () => null)], 'no other field in fields() has that attribute'],
    'a secret' => [[Secret::make('Token'), Text::make('Title')->dependsOn('token', fn () => null)], 'no value it can read'],
    'an inline editable source' => [[Text::make('Status')->inlineEditable(), Text::make('Title')->dependsOn('status', fn () => null)], 'cannot be edited inline'],
    'an inline editable field' => [[Text::make('Status'), Text::make('Title')->inlineEditable()->dependsOn('status', fn () => null)], 'cannot be edited inline'],
    'a field missing from the form' => [[Text::make('Status')->hideWhenCreating(), Text::make('Title')->dependsOn('status', fn () => null)], 'must be on every form'],
    'a cycle' => [[Text::make('Title')->dependsOn('slug', fn () => null), Text::make('Slug')->dependsOn('title', fn () => null)], 'depend on each other'],
]);

it('refuses dependsOn() on a repeater sub-field', function () {
    Repeater::make('Faq')->fields([Text::make('Question'), Select::make('Answer')->dependsOn('question', fn () => null)]);
})->throws(LogicException::class, 'cannot use dependsOn()');
