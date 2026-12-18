<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\FormActionPostResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Category::class, OpenPolicy::class);
    Admin::resources([FormActionPostResource::class, CategoryResource::class]);
    FormActionPostResource::$received = [];

    FormActionPostResource::$actions = [
        Action::make('File')
            ->visibleWhen(fn (Post $post): bool => $post->getAttribute('title') !== 'Locked')
            ->fields([
                BelongsTo::make('Shelf')->resource(CategoryResource::class)->rules(['required']),
                BelongsToMany::make('Labels')->resource(CategoryResource::class)->scopeOptions(fn (Builder $query) => $query->where('name', 'not like', 'Old%')),
                Boolean::make('Archive'),
                BelongsTo::make('Archive shelf', 'archive_shelf')->resource(CategoryResource::class)->showWhen('archive', true),
            ])
            ->fillUsing(fn (Post $post): array => ['shelf' => Category::query()->firstWhere('name', 'Lighting'), 'labels' => Category::query()->pluck('id')->reverse()->values()])
            ->auditData()
            ->handle(function (Post $post, array $data): ActionResult {
                FormActionPostResource::$received[] = $data;

                return ActionResult::message('Filed');
            }),
        Action::make('Sort')->standalone()
            ->fields([BelongsTo::make('Shelf')->resource(CategoryResource::class), Text::make('Note')])
            ->handle(function (array $data): void {
                FormActionPostResource::$received[] = $data;
            }),
    ];

    FormActionPostResource::$bulkActions = [
        BulkAction::make('Move')
            ->fields([BelongsTo::make('Shelf')->resource(CategoryResource::class)->rules(['required'])])
            ->handle(function (Collection $posts, array $data): void {
                FormActionPostResource::$received[] = [$posts->modelKeys(), $data['shelf']?->getKey()];
            }),
    ];

    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    FormActionPostResource::$received = [];
    FormActionPostResource::$actions = null;
    FormActionPostResource::$bulkActions = null;
});

function shelf(string $name, bool $isHidden = false): Category
{
    return Category::query()->create(['name' => $name, 'is_hidden' => $isHidden]);
}

function fileAction(Post $post, array $data): TestResponse
{
    return postJson(route('admin.api.records.actions.run', ['form-action-posts', $post, 'file']), ['data' => $data]);
}

function shelfOptions(Post $post, string $attribute = 'shelf', array $query = []): TestResponse
{
    return getJson(route('admin.api.records.actions.options', ['form-action-posts', $post, 'file', $attribute, ...$query]));
}

it('starts with the filled records and their titles, leaving out those it does not offer', function () {
    $lighting = shelf('Lighting');
    $garden = shelf('Garden');
    $old = shelf('Old stock');
    shelf('Secret', isHidden: true);

    $form = getJson(route('admin.api.records.actions.form', ['form-action-posts', Post::factory()->create(), 'file']))->assertOk();

    expect($form->json('data.values'))->toBe(['shelf' => $lighting->getKey(), 'labels' => [$garden->getKey(), $lighting->getKey()], 'archive' => false, 'archive_shelf' => null])
        ->and($form->json('data.labels'))->toBe(['shelf' => 'Lighting', 'labels' => [(string) $garden->getKey() => 'Garden', (string) $lighting->getKey() => 'Lighting']])
        ->and($old->getKey())->not->toBeIn($form->json('data.values.labels'));

    expect(array_column($form->json('data.fields'), 'component'))->toBe(['belongs-to', 'belongs-to-many', 'boolean', 'belongs-to']);
});

it('sends labels as an object even when there are none', function () {
    $form = getJson(route('admin.api.actions.form', ['form-action-posts', 'sort']))->assertOk();

    expect($form->getContent())->toContain('"labels":{}');
});

it('passes the chosen models to the handler, in the order chosen', function () {
    $lighting = shelf('Lighting');
    $garden = shelf('Garden');
    $kitchen = shelf('Kitchen');

    fileAction(Post::factory()->create(), ['shelf' => $lighting->getKey(), 'labels' => [$kitchen->getKey(), $garden->getKey()]])
        ->assertOk()
        ->assertJsonPath('data.message', 'Filed');

    [$data] = FormActionPostResource::$received;

    expect($data['shelf'])->toBeInstanceOf(Category::class)
        ->and($data['shelf']->is($lighting))->toBeTrue()
        ->and($data['labels'])->toBeInstanceOf(Collection::class)
        ->and($data['labels']->modelKeys())->toBe([$kitchen->getKey(), $garden->getKey()])
        ->and($data['archive'])->toBeFalse()
        ->and($data['archive_shelf'])->toBeNull();
});

it('gives null and an empty collection when nothing is chosen', function () {
    shelf('Lighting');

    postJson(route('admin.api.actions.run', ['form-action-posts', 'sort']), ['data' => ['note' => 'x']])->assertOk();
    fileAction(Post::factory()->create(), ['shelf' => Category::query()->value('id')])->assertOk();

    expect(FormActionPostResource::$received[0])->toBe(['shelf' => null, 'note' => 'x'])
        ->and(FormActionPostResource::$received[1]['labels'])->toBeInstanceOf(Collection::class)
        ->and(FormActionPostResource::$received[1]['labels'])->toBeEmpty();
});

it('refuses records outside the related scope or the field scope, and runs nothing', function (Closure $data, string $error) {
    $post = Post::factory()->create();
    shelf('Lighting');
    shelf('Secret', isHidden: true);
    shelf('Old stock');

    fileAction($post, $data())->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(FormActionPostResource::$received)->toBe([]);
})->with([
    'hidden by the related query' => [fn () => ['shelf' => Category::query()->firstWhere('name', 'Secret')->getKey()], 'shelf'],
    'missing' => [fn () => ['shelf' => 999], 'shelf'],
    'not a key' => [fn () => ['shelf' => ['a' => 1]], 'shelf'],
    'required' => [fn () => ['shelf' => null], 'shelf'],
    'outside scopeOptions()' => [fn () => ['shelf' => Category::query()->firstWhere('name', 'Lighting')->getKey(), 'labels' => [Category::query()->firstWhere('name', 'Old stock')->getKey()]], 'labels'],
    'one of several hidden' => [fn () => ['shelf' => Category::query()->firstWhere('name', 'Lighting')->getKey(), 'labels' => [Category::query()->firstWhere('name', 'Lighting')->getKey(), Category::query()->firstWhere('name', 'Secret')->getKey()]], 'labels'],
]);

it('neither checks nor loads a relationship its condition hides', function () {
    $lighting = shelf('Lighting');

    fileAction(Post::factory()->create(), ['shelf' => $lighting->getKey(), 'archive' => false, 'archive_shelf' => 999])->assertOk();
    fileAction(Post::factory()->create(), ['shelf' => $lighting->getKey(), 'archive' => true, 'archive_shelf' => 999])->assertUnprocessable()->assertJsonValidationErrors('archive_shelf');

    expect(FormActionPostResource::$received)->toHaveCount(1)
        ->and(FormActionPostResource::$received[0]['archive_shelf'])->toBeNull();
});

it('keeps the titles of the chosen records in the history', function () {
    $lighting = shelf('Lighting');
    $garden = shelf('Garden');

    fileAction(Post::factory()->create(), ['shelf' => $lighting->getKey(), 'labels' => [$garden->getKey(), $lighting->getKey()]])->assertOk();

    expect(AdminAuditLog::query()->sole()->meta['input'])->toBe([
        ['label' => 'Shelf', 'value' => 'Lighting'],
        ['label' => 'Labels', 'value' => 'Garden, Lighting'],
        ['label' => 'Archive', 'value' => 'No'],
    ]);
});

it('lists the records a field offers, one page at a time', function () {
    $post = Post::factory()->create();
    $lighting = shelf('Lighting');
    shelf('Secret', isHidden: true);
    $old = shelf('Old stock');
    Category::query()->insert(array_map(fn (int $number): array => ['name' => "Bulk $number", 'is_hidden' => false], range(1, 30)));

    shelfOptions($post)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.has_more', true);
    shelfOptions($post, query: ['page' => 2])->assertOk()->assertJsonCount(7, 'data')->assertJsonPath('meta.has_more', false);

    shelfOptions($post, query: ['search' => 'light'])->assertOk()->assertExactJson([
        'data' => [['id' => $lighting->getKey(), 'title' => 'Lighting']],
        'meta' => ['has_more' => false],
    ]);

    expect(collect(shelfOptions($post, 'labels', ['search' => 'o'])->json('data'))->pluck('title')->all())->not->toContain('Old stock', 'Secret')
        ->and(collect(shelfOptions($post, query: ['search' => 'o'])->json('data'))->pluck('id')->all())->toContain($old->getKey());
});

it('lists options only for relationship fields of the form', function (string $action, string $attribute) {
    getJson(route('admin.api.records.actions.options', ['form-action-posts', Post::factory()->create(), $action, $attribute]))->assertNotFound();
})->with([
    'a field that is not a relationship' => ['file', 'archive'],
    'an unknown field' => ['file', 'missing'],
    'an unknown action' => ['missing', 'shelf'],
    'a standalone action' => ['sort', 'shelf'],
]);

it('repeats every check of running the action for its options', function (string $user, string $title, int $status) {
    $post = Post::factory()->create(['title' => $title]);
    actingAs(User::query()->firstWhere('name', $user) ?? User::named($user), 'admin');

    shelfOptions($post)->assertStatus($status);
})->with([
    'hidden for this record' => ['editor', 'Locked', 403],
    'refused ability' => ['viewer', 'Open', 403],
    'outsider' => ['outsider', 'Open', 403],
]);

it('refuses options of a related resource the admin may not list', function () {
    actingAs(User::named('no-catalog'), 'admin');

    getJson(route('admin.api.actions.options', ['form-action-posts', 'sort', 'shelf']))->assertForbidden();
});

it('refuses guests', function () {
    $post = Post::factory()->create();
    auth('admin')->logout();

    shelfOptions($post)->assertUnauthorized();
});

it('lists the options of a standalone action', function () {
    $lighting = shelf('Lighting');

    getJson(route('admin.api.actions.options', ['form-action-posts', 'sort', 'shelf']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $lighting->getKey());

    getJson(route('admin.api.actions.options', ['form-action-posts', 'sort', 'note']))->assertNotFound();
});

it('lists the options of a bulk action for the selected records, and passes the chosen model', function () {
    $posts = Post::factory()->count(2)->create();
    $lighting = shelf('Lighting');

    getJson(route('admin.api.bulk-actions.options', ['form-action-posts', 'move', 'shelf', 'ids' => $posts->modelKeys()]))
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Lighting');

    postJson(route('admin.api.bulk-actions.run', ['form-action-posts', 'move']), ['ids' => $posts->modelKeys(), 'data' => ['shelf' => $lighting->getKey()]])->assertOk();

    expect(FormActionPostResource::$received)->toBe([[$posts->modelKeys(), $lighting->getKey()]]);
});

it('repeats the checks of a bulk action for its options', function () {
    $post = Post::factory()->create();

    getJson(route('admin.api.bulk-actions.options', ['form-action-posts', 'move', 'shelf']))->assertUnprocessable()->assertJsonValidationErrors('ids');
    getJson(route('admin.api.bulk-actions.options', ['form-action-posts', 'move', 'shelf', 'ids' => [$post->getKey(), 999]]))->assertUnprocessable();

    actingAs(User::named('viewer'), 'admin');
    getJson(route('admin.api.bulk-actions.options', ['form-action-posts', 'move', 'shelf', 'ids' => [$post->getKey()]]))->assertForbidden();
});

it('fills a relationship from keys as well as models, and ignores what it cannot read', function () {
    $lighting = shelf('Lighting');
    FormActionPostResource::$actions = [
        Action::make('Keys')->standalone()
            ->fields([BelongsTo::make('Shelf')->resource(CategoryResource::class), BelongsToMany::make('Labels')->resource(CategoryResource::class)])
            ->fillUsing(fn (): array => ['shelf' => (string) $lighting->getKey(), 'labels' => [$lighting->getKey(), $lighting, null, 999, ['x']]])
            ->handle(fn () => null),
    ];

    getJson(route('admin.api.actions.form', ['form-action-posts', 'keys']))
        ->assertOk()
        ->assertJsonPath('data.values.shelf', $lighting->getKey())
        ->assertJsonPath('data.values.labels', [$lighting->getKey()])
        ->assertJsonPath('data.labels.shelf', 'Lighting');
});
