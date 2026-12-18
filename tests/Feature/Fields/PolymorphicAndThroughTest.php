<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\HasManyThrough;
use WebtopUs\Admin\Fields\HasOneThrough;
use WebtopUs\Admin\Fields\MorphOne;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Comment;
use WebtopUs\Admin\Tests\Fixtures\Crate;
use WebtopUs\Admin\Tests\Fixtures\CrateResource;
use WebtopUs\Admin\Tests\Fixtures\Crew;
use WebtopUs\Admin\Tests\Fixtures\CrewCommentResource;
use WebtopUs\Admin\Tests\Fixtures\CrewResource;
use WebtopUs\Admin\Tests\Fixtures\Depot;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();

    foreach ([Crew::class, Crate::class, Comment::class] as $model) {
        Gate::policy($model, OpenPolicy::class);
    }

    Admin::resources([CrewResource::class, CrateResource::class, CrewCommentResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function crewWithCrates(string $name, array $crateNames, int $skippedCrateIds = 0): Crew
{
    $crew = Crew::query()->create(['name' => $name]);
    $depot = Depot::query()->create(['crew_id' => $crew->getKey(), 'name' => "{$name} depot"]);

    foreach ($crateNames as $index => $crateName) {
        Crate::query()->create(['depot_id' => $depot->getKey(), 'name' => $crateName, ...($index === 0 && $skippedCrateIds > 0 ? ['id' => $skippedCrateIds] : [])]);
    }

    return $crew;
}

function crewRelated(Crew $crew, string $attribute, string $suffix = '', array $query = []): TestResponse
{
    return getJson(route('admin.api.records.related'.$suffix, ['crews', $crew, $attribute, ...$query]));
}

function labelRows(): array
{
    return DB::table('labelables')->orderBy('labelable_type')->orderBy('category_id')->get(['category_id', 'labelable_id', 'labelable_type', 'position'])->map(fn ($row) => array_values((array) $row))->all();
}

it('edits a MorphToMany relationship and leaves rows of other types alone', function () {
    $red = Category::query()->create(['name' => 'Red']);
    $blue = Category::query()->create(['name' => 'Blue']);

    $id = postJson(route('admin.api.records.store', 'crews'), ['name' => 'Crew', 'labels' => [$red->getKey()]])
        ->assertCreated()
        ->assertJsonPath('data.fields.labels', [$red->getKey()])
        ->assertJsonPath('data.labels.labels', [$red->getKey() => 'Red'])
        ->json('data.id');

    DB::table('labelables')->insert(['category_id' => $red->getKey(), 'labelable_id' => $id, 'labelable_type' => 'other', 'position' => 5]);

    putJson(route('admin.api.records.update', ['crews', $id]), ['name' => 'Crew', 'labels' => [$blue->getKey()]])->assertOk()->assertJsonPath('data.fields.labels', [$blue->getKey()]);

    expect(labelRows())->toBe([
        [$blue->getKey(), $id, Crew::class, 0],
        [$red->getKey(), $id, 'other', 5],
    ]);

    getJson(route('admin.api.records.index', 'crews'))->assertJsonPath('data.0.fields.labels', [$blue->getKey()]);

    deleteJson(route('admin.api.records.destroy', ['crews', $id]))->assertNoContent();

    expect(labelRows())->toBe([[$red->getKey(), $id, 'other', 5]]);
});

it('edits a MorphedByMany relationship and leaves rows of other types alone', function () {
    $red = Category::query()->create(['name' => 'Red']);
    $crew = Crew::query()->create(['name' => 'Crew']);
    DB::table('labelables')->insert(['category_id' => $crew->getKey(), 'labelable_id' => $red->getKey(), 'labelable_type' => 'other', 'position' => 1]);

    putJson(route('admin.api.records.update', ['crews', $crew]), ['name' => 'Crew', 'labelled' => [$red->getKey()]])->assertOk()->assertJsonPath('data.fields.labelled', [$red->getKey()]);

    expect(labelRows())->toBe([
        [$crew->getKey(), $red->getKey(), Category::class, 0],
        [$crew->getKey(), $red->getKey(), 'other', 1],
    ]);

    putJson(route('admin.api.records.update', ['crews', $crew]), ['name' => 'Crew', 'labelled' => []])->assertOk();

    expect(labelRows())->toBe([[$crew->getKey(), $red->getKey(), 'other', 1]]);
});

it('edits pivot fields of a MorphToMany relationship for its own type only', function () {
    $red = Category::query()->create(['name' => 'Red']);
    $crew = Crew::query()->create(['name' => 'Crew']);
    DB::table('labelables')->insert(['category_id' => $red->getKey(), 'labelable_id' => $crew->getKey(), 'labelable_type' => 'other', 'position' => 5]);
    $field = BelongsToMany::make('Labels')->resource(CategoryResource::class)->pivotFields([Number::make('Position')]);

    foreach ([2, 3] as $position) {
        $field->fill($crew, [['id' => $red->getKey(), 'pivot' => ['position' => $position]]]);
        $field->afterSave($crew);
    }

    expect(labelRows())->toBe([
        [$red->getKey(), $crew->getKey(), Crew::class, 3],
        [$red->getKey(), $crew->getKey(), 'other', 5],
    ])->and($field->resolve($crew))->toEqual([['id' => $red->getKey(), 'pivot' => ['position' => 3]]]);
});

it('shows a MorphOne record of this type only', function () {
    $crew = Crew::query()->create(['name' => 'Crew']);
    $category = Category::query()->create(['id' => $crew->getKey(), 'name' => 'Same key']);
    Comment::query()->create(['body' => 'On the category', 'commentable_type' => Category::class, 'commentable_id' => $category->getKey()]);

    crewRelated($crew, 'comment', '.record')->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.exists', false);

    Comment::query()->create(['body' => 'On the crew', 'commentable_type' => Crew::class, 'commentable_id' => $crew->getKey()]);

    crewRelated($crew, 'comment', '.record')->assertJsonPath('data.fields.body', 'On the crew')->assertJsonPath('meta.exists', true);
});

it('names the MorphTo field and type a MorphOne create form starts with', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'crews'))->json('data.fields'))->keyBy('attribute');

    expect($fields['comment']['component'])->toBe('morph-one')
        ->and($fields['comment']['meta'])->toBe(['panel' => true, 'resource' => 'crew-comments', 'inverse' => 'commentable', 'inverse_type' => 'crews'])
        ->and($fields['comment']['visibility'])->toBe(['index' => false, 'detail' => true, 'create' => false, 'update' => false]);
});

it('lists a HasManyThrough relationship with search, pages and the related scope', function () {
    $crew = crewWithCrates('North', ['Cables', 'Lamps', 'Ropes'], skippedCrateIds: 50);
    crewWithCrates('South', ['Cables of others']);
    Crate::query()->where('name', 'Ropes')->update(['is_hidden' => true]);

    $response = crewRelated($crew, 'crates')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.per_page', 2);

    expect(collect($response->json('data'))->pluck('title')->all())->toBe(['Lamps', 'Cables'])
        ->and(collect($response->json('data'))->pluck('id')->all())->toBe([51, 50]);

    crewRelated($crew, 'crates', '', ['search' => 'cab'])->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Cables');
});

it('shows a HasOneThrough record by its own key, never that of the model in between', function () {
    crewWithCrates('First', ['Wrong crate']);
    $crew = crewWithCrates('North', ['Cables'], skippedCrateIds: 50);

    crewRelated($crew, 'crate', '.record')->assertOk()->assertJsonPath('data.id', 50)->assertJsonPath('data.title', 'Cables')->assertJsonPath('meta.exists', true);

    Crate::query()->whereKey(50)->update(['is_hidden' => true]);
    crewRelated($crew, 'crate', '.record')->assertJsonPath('data', null)->assertJsonPath('meta.exists', true);

    crewRelated(Crew::query()->create(['name' => 'Empty']), 'crate', '.record')->assertJsonPath('data', null)->assertJsonPath('meta.exists', false);
});

it('offers no create, attach or detach through another model', function () {
    $crew = crewWithCrates('North', ['Cables']);
    $fields = collect(getJson(route('admin.api.resources.show', 'crews'))->json('data.fields'))->keyBy('attribute');

    expect($fields['crates']['component'])->toBe('has-many-through')
        ->and($fields['crates']['meta'])->toBe(['panel' => true, 'resource' => 'crates', 'inverse' => null, 'attachable' => false, 'detachable' => false, 'creatable' => false])
        ->and($fields['crate']['component'])->toBe('has-one-through')
        ->and($fields['crate']['meta'])->toBe(['panel' => true, 'resource' => 'crates', 'inverse' => null, 'creatable' => false]);

    crewRelated($crew, 'crates', '.attachable')->assertNotFound();
    postJson(route('admin.api.records.related.attach', ['crews', $crew, 'crates']), ['key' => 1])->assertNotFound();
    deleteJson(route('admin.api.records.related.detach', ['crews', $crew, 'crates', 1]))->assertNotFound();
});

it('refuses admins who may not list the related model, and those outside', function () {
    $crew = crewWithCrates('North', ['Cables']);
    $policy = new class extends OpenPolicy
    {
        public function viewAny(User $user): bool
        {
            return false;
        }
    };
    Gate::policy(Crate::class, $policy::class);

    crewRelated($crew, 'crates')->assertForbidden();
    crewRelated($crew, 'crate', '.record')->assertForbidden();

    actingAs(User::named('outsider'), 'admin');
    crewRelated($crew, 'crates')->assertForbidden();
});

it('never writes, exports, duplicates or audits these relationships', function () {
    foreach ([MorphOne::make('Comment'), HasManyThrough::make('Crates'), HasOneThrough::make('Crate')] as $field) {
        expect($field->isExportable())->toBeFalse()
            ->and($field->isDuplicable())->toBeFalse()
            ->and($field->isAuditable())->toBeFalse();
    }
});

it('throws for another kind of relationship, and for attaching through another model', function (Closure $configure) {
    $configure();
})->with([
    'morph one' => [fn () => MorphOne::make('Crates')->resource(CrateResource::class)->forResource(new CrewResource)->resolve(new Crew)],
    'has many through' => [fn () => HasManyThrough::make('Crate')->resource(CrateResource::class)->forResource(new CrewResource)],
    'has one through' => [fn () => HasOneThrough::make('Labels')->resource(CrateResource::class)->forResource(new CrewResource)],
    'attachable' => [fn () => HasManyThrough::make('Crates')->attachable()],
    'detachable' => [fn () => HasManyThrough::make('Crates')->detachable()],
])->throws(LogicException::class);
