<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\KeyValue;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Crew;
use WebtopUs\Admin\Tests\Fixtures\CrewResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Gate::policy(Crew::class, OpenPolicy::class);
    Admin::resources([CrewResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function pivotCategory(string $name, bool $isHidden = false): Category
{
    return Category::query()->create(['name' => $name, 'is_hidden' => $isHidden]);
}

/**
 * @param  array<string, mixed>  $pivot
 * @return array{id: mixed, pivot: array<string, mixed>}
 */
function pivotRow(Category $category, array $pivot = []): array
{
    return ['id' => $category->getKey(), 'pivot' => ['quantity' => 1, ...$pivot]];
}

function saveCrew(array $attributes, ?Crew $crew = null): TestResponse
{
    return $crew === null
        ? postJson(route('admin.api.records.store', 'crews'), ['name' => 'Crew', ...$attributes])
        : putJson(route('admin.api.records.update', ['crews', $crew]), ['name' => 'Crew', ...$attributes]);
}

it('attaches records with their pivot values and returns them as rows', function () {
    $sound = pivotCategory('Sound');
    $light = pivotCategory('Light');

    $response = saveCrew(['categories' => [
        pivotRow($sound, ['quantity' => 3, 'role' => 'lead', 'days' => ['mon', 'tue'], 'since' => '2026-03-01', 'is_lead' => true]),
        pivotRow($light),
    ]])->assertCreated()->assertJsonPath('data.labels.categories', [$sound->getKey() => 'Sound', $light->getKey() => 'Light']);

    expect($response->json('data.fields.categories'))->toEqual([
        ['id' => $sound->getKey(), 'pivot' => ['quantity' => 3, 'role' => 'lead', 'days' => ['mon', 'tue'], 'since' => '2026-03-01', 'is_lead' => true]],
        ['id' => $light->getKey(), 'pivot' => ['quantity' => 1, 'role' => null, 'days' => [], 'since' => null, 'is_lead' => false]],
    ]);

    expect(DB::table('category_crew')->where('category_id', $sound->getKey())->first())
        ->quantity->toBe(3)
        ->days->toBe('["mon","tue"]')
        ->created_at->not->toBeNull();
});

it('updates, adds and detaches rows, and keeps pivot columns no field declares', function () {
    $sound = pivotCategory('Sound');
    $light = pivotCategory('Light');
    $stage = pivotCategory('Stage');
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach([$sound->getKey() => ['quantity' => 2, 'secret_note' => 'keep me'], $light->getKey() => ['quantity' => 5, 'secret_note' => null]]);

    saveCrew(['categories' => [pivotRow($sound, ['quantity' => 9]), pivotRow($stage, ['quantity' => 4])]], $crew)->assertOk();

    expect(DB::table('category_crew')->orderBy('category_id')->get(['category_id', 'quantity', 'secret_note'])->map(fn ($row) => (array) $row)->all())->toBe([
        ['category_id' => $sound->getKey(), 'quantity' => 9, 'secret_note' => 'keep me'],
        ['category_id' => $stage->getKey(), 'quantity' => 4, 'secret_note' => null],
    ]);
});

it('leaves the rows alone when the field is not sent, and detaches all for an empty list', function () {
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach(pivotCategory('Sound')->getKey(), ['quantity' => 7]);

    saveCrew([], $crew)->assertOk();
    expect(DB::table('category_crew')->value('quantity'))->toBe(7);

    saveCrew(['categories' => []], $crew)->assertOk();
    expect(DB::table('category_crew')->count())->toBe(0);
});

it('keeps attached records the related scope hides, with their pivot values', function () {
    $hidden = pivotCategory('Hidden', isHidden: true);
    $sound = pivotCategory('Sound');
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach([$hidden->getKey() => ['quantity' => 8, 'role' => 'lead']]);

    getJson(route('admin.api.records.edit', ['crews', $crew]))->assertJsonPath('data.fields.categories', []);

    saveCrew(['categories' => [pivotRow($sound)]], $crew)->assertOk();

    expect(DB::table('category_crew')->where('category_id', $hidden->getKey())->first())->quantity->toBe(8)->role->toBe('lead');

    saveCrew(['categories' => [pivotRow($hidden, ['quantity' => 1])]], $crew)->assertUnprocessable()->assertJsonValidationErrors('categories');
});

it('refuses rows that are malformed, repeated, unknown or break a pivot rule', function (Closure $rows, string $errorKey) {
    saveCrew(['categories' => $rows(pivotCategory('Sound'))])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'plain keys' => [fn (Category $category) => [$category->getKey()], 'categories'],
    'not a list' => [fn () => 'x', 'categories'],
    'unknown key' => [fn () => [['id' => 999, 'pivot' => ['quantity' => 1]]], 'categories'],
    'missing key' => [fn () => [['pivot' => ['quantity' => 1]]], 'categories.0.id'],
    'repeated' => [fn (Category $category) => [pivotRow($category), pivotRow($category)], 'categories.1.id'],
    'undeclared part' => [fn (Category $category) => [[...pivotRow($category), 'extra' => 1]], 'categories.0'],
    'undeclared column' => [fn (Category $category) => [pivotRow($category, ['secret_note' => 'x'])], 'categories.0.pivot'],
    'another parent' => [fn (Category $category) => [pivotRow($category, ['crew_id' => 99])], 'categories.0.pivot'],
    'missing required' => [fn (Category $category) => [['id' => $category->getKey(), 'pivot' => []]], 'categories.0.pivot.quantity'],
    'no pivot' => [fn (Category $category) => [['id' => $category->getKey()]], 'categories.0.pivot.quantity'],
    'below min' => [fn (Category $category) => [pivotRow($category, ['quantity' => 0])], 'categories.0.pivot.quantity'],
    'unknown option' => [fn (Category $category) => [pivotRow($category, ['role' => 'boss'])], 'categories.0.pivot.role'],
    'unknown item' => [fn (Category $category) => [pivotRow($category, ['days' => ['sun']])], 'categories.0.pivot.days.0'],
    'too many' => [fn () => array_map(fn (int $number) => pivotRow(pivotCategory("C{$number}")), range(1, 4)), 'categories'],
]);

it('names pivot errors by position and column', function () {
    $response = saveCrew(['categories' => [pivotRow(pivotCategory('Sound')), pivotRow(pivotCategory('Light'), ['quantity' => null])]]);

    expect($response->json('errors')['categories.1.pivot.quantity'][0])->toBe('The Categories #2 Quantity field is required.');
});

it('uses the casts and the accessor of a custom pivot class', function () {
    $sound = pivotCategory('Sound');
    $row = ['id' => $sound->getKey(), 'pivot' => ['days' => ['tue'], 'since' => '2026-05-06', 'is_lead' => true]];

    $id = saveCrew(['castCategories' => [$row]])->assertCreated()->assertJsonPath('data.fields.castCategories', [$row])->json('data.id');

    expect(DB::table('category_crew')->sole())->days->toBe('["tue"]')->since->toStartWith('2026-05-06');

    $row['pivot']['days'] = ['mon', 'tue'];
    saveCrew(['castCategories' => [$row]], Crew::query()->findOrFail($id))->assertOk()->assertJsonPath('data.fields.castCategories', [$row]);

    expect(DB::table('category_crew')->sole()->days)->toBe('["mon","tue"]');
});

it('reads pivot values on lists without a query per row', function () {
    $sound = pivotCategory('Sound');

    foreach (range(1, 3) as $number) {
        Crew::query()->create(['name' => "Crew {$number}"])->categories()->attach($sound->getKey(), ['quantity' => $number]);
    }

    Model::preventLazyLoading();
    DB::enableQueryLog();
    $response = getJson(route('admin.api.records.index', 'crews'))->assertOk();
    Model::preventLazyLoading(false);

    expect(collect($response->json('data'))->pluck('fields.categories.0.pivot.quantity')->all())->toBe([3, 2, 1])
        ->and(count(DB::getQueryLog()))->toBeLessThan(10);
});

it('reloads a relationship that was loaded without its pivot columns, so a value is never read as empty', function () {
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach(pivotCategory('Sound')->getKey(), ['quantity' => 6]);
    $crew->load('categories');

    expect((new CrewResource)->field('categories')?->resolve($crew)[0]['pivot']['quantity'])->toEqual(6);
});

it('describes the pivot fields, and changes nothing for a field without them', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'crews'))->json('data.fields'))->keyBy('attribute');

    expect($fields['categories']['component'])->toBe('belongs-to-many-pivot')
        ->and(array_column($fields['categories']['meta']['pivot_fields'], 'attribute'))->toBe(['quantity', 'role', 'days', 'since', 'is_lead'])
        ->and($fields['categories']['meta']['related_label'])->toBe('category')
        ->and($fields['categories']['meta']['owns_item_errors'])->toBeTrue()
        ->and($fields['labels']['component'])->toBe('belongs-to-many')
        ->and($fields['labels']['meta'])->toBe([]);
});

it('records changed pivot values in the audit log', function () {
    $sound = pivotCategory('Sound');
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach($sound->getKey(), ['quantity' => 2]);

    saveCrew(['categories' => [pivotRow($sound, ['quantity' => 3])]], $crew)->assertOk();

    $change = AdminAuditLog::query()->sole()->changes['categories'];

    expect($change['old'][0]['pivot']['quantity'])->toEqual(2)
        ->and($change['new'][0]['pivot']['quantity'])->toEqual(3)
        ->and($change['new_label'])->toBe([$sound->getKey() => 'Sound']);
});

it('exports titles with their pivot values', function () {
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach(pivotCategory('Sound')->getKey(), ['quantity' => 2, 'role' => 'lead']);

    $field = (new CrewResource)->field('categories');

    expect($field?->exportValue($crew))->toBe('Sound (Quantity: 2, Role: Lead, Lead: No)')
        ->and($field?->exportValue(Crew::query()->create(['name' => 'Empty'])))->toBeNull();
});

it('detaches the rows of a deleted record', function () {
    $crew = Crew::query()->create(['name' => 'Crew']);
    $crew->categories()->attach(pivotCategory('Sound')->getKey());

    deleteJson(route('admin.api.records.destroy', ['crews', $crew]))->assertNoContent();

    expect(DB::table('category_crew')->count())->toBe(0);
});

it('refuses pivot fields it cannot store', function (Closure $configure) {
    $configure(BelongsToMany::make('Categories')->resource(CategoryResource::class));
})->with([
    'none' => [fn (BelongsToMany $field) => $field->pivotFields([])],
    'key value' => [fn (BelongsToMany $field) => $field->pivotFields([KeyValue::make('Settings')])],
    'conditional' => [fn (BelongsToMany $field) => $field->pivotFields([Text::make('Role')->showWhen('quantity', 1)])],
    'translatable' => [fn (BelongsToMany $field) => $field->pivotFields([Text::make('Role')->translatable()])],
    'read-only' => [fn (BelongsToMany $field) => $field->pivotFields([Text::make('Role')->readonly()])],
    'repeated' => [fn (BelongsToMany $field) => $field->pivotFields([Number::make('Quantity'), Date::make('Quantity')])],
    'a key' => [fn (BelongsToMany $field) => $field->pivotFields([Number::make('Crew', 'crew_id')])->forResource(new CrewResource)],
    'the morph type' => [fn () => BelongsToMany::make('Labels')->resource(CategoryResource::class)->pivotFields([Text::make('Type', 'labelable_type')])->forResource(new CrewResource)],
])->throws(LogicException::class);
