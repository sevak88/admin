<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Tests\Fixtures\BulkPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([BulkPostResource::class]);
    BulkPostResource::$ran = [];
    BulkPostResource::$bulkActions = null;
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    BulkPostResource::$ran = [];
    BulkPostResource::$bulkActions = null;
});

/**
 * @param  array<int, mixed>  $ids
 */
function runBulkAction(string $action, array $ids, string $resource = 'bulk-posts'): TestResponse
{
    return postJson(route('admin.api.bulk-actions.run', [$resource, $action]), ['ids' => $ids]);
}

describe('definitions', function () {
    it('has no bulk actions by default', function () {
        getJson(route('admin.api.resources.show', 'posts'))
            ->assertOk()
            ->assertJsonPath('data.bulk_actions', []);
    });

    it('describes the bulk actions with the ability each record needs', function () {
        $actions = collect(getJson(route('admin.api.resources.show', 'bulk-posts'))->assertOk()->json('data.bulk_actions'));

        expect($actions->pluck('key')->all())->toBe(['reset-views', 'count', 'export', 'secret', 'delete'])
            ->and($actions->firstWhere('key', 'reset-views'))->toBe([
                'key' => 'reset-views',
                'label' => 'Reset views',
                'icon' => 'refresh-cw',
                'confirm' => 'Run Reset views on the :count selected records?',
                'destructive' => false,
                'url' => null,
                'new_tab' => false,
                'form' => false,
                'ability' => 'update',
            ])
            ->and($actions->firstWhere('key', 'delete'))->toMatchArray([
                'label' => 'Delete',
                'icon' => 'trash',
                'confirm' => 'The :count selected records will be permanently deleted.',
                'destructive' => true,
                'ability' => 'delete',
            ]);
    });

    it('leaves out actions the admin may not run', function () {
        actingAs(User::named('viewer'), 'admin');
        BulkPostResource::$bulkActions = [
            BulkAction::make('Secret')->canRun(fn (User $user): bool => $user->name === 'editor'),
            BulkAction::make('Open'),
        ];

        expect(getJson(route('admin.api.resources.show', 'bulk-posts'))->json('data.bulk_actions.*.key'))->toBe(['open']);
    });

    it('leaves out actions whose ability the resource denies', function () {
        $resource = new class extends BulkPostResource
        {
            public function deniedActions(): array
            {
                return [RecordAction::Delete];
            }
        };

        expect(array_map(fn (BulkAction $action): string => $action->key, $resource->bulkActionsFor(auth('admin')->user())))
            ->not->toContain('delete');
    });

    it('refuses two bulk actions with one key', function () {
        BulkPostResource::$bulkActions = [BulkAction::make('Go'), BulkAction::make('Go again', 'go')];

        (new BulkPostResource)->bulkActionsFor(auth('admin')->user());
    })->throws(LogicException::class, 'two bulk actions with the key [go]');

    it('refuses an invalid key and the create ability', function (Closure $make, string $message) {
        $make();
    })->with([
        'key' => [fn () => BulkAction::make('Go', 'Not valid'), 'not a valid bulk action key'],
        'create' => [fn () => BulkAction::make('Go')->ability(RecordAction::Create), 'cannot need the create ability'],
    ])->throws(InvalidArgumentException::class);
});

describe('running', function () {
    it('runs a bulk action on the selected records only', function () {
        [$first, $second, $third] = Post::factory()->count(3)->create(['views' => 5]);

        runBulkAction('reset-views', [$first->getKey(), (string) $third->getKey()])
            ->assertOk()
            ->assertExactJson(['data' => ['type' => 'message', 'message' => 'Reset 2 posts', 'url' => null]]);

        expect(BulkPostResource::$ran)->toBe([[$first->getKey(), $third->getKey()]])
            ->and($second->fresh()?->getAttribute('views'))->toBe(5)
            ->and($first->fresh()?->getAttribute('views'))->toBe(0);
    });

    it('shows a default message when the handler returns nothing', function () {
        $post = Post::factory()->create();

        runBulkAction('count', [$post->getKey()])->assertOk()->assertJsonPath('data.message', 'Count done');
    });

    it('downloads what the handler returns', function () {
        [$first, $second] = Post::factory()->count(2)->create();

        $response = runBulkAction('export', [$first->getKey(), $second->getKey()])->assertOk();

        expect($response->streamedContent())->toBe("{$first->getKey()},{$second->getKey()}")
            ->and($response->headers->get('Content-Disposition'))->toContain('posts.csv');
    });

    it('deletes the selected records', function () {
        [$first, $second, $third] = Post::factory()->count(3)->create();

        runBulkAction('delete', [$first->getKey(), $third->getKey()])
            ->assertOk()
            ->assertJsonPath('data.message', 'Deleted 2 bulk posts');

        assertDatabaseCount('posts', 1);
        assertDatabaseHas('posts', ['id' => $second->getKey()]);
    });

    it('names a single deleted record in the singular', function () {
        $post = Post::factory()->create();

        runBulkAction('delete', [$post->getKey()])->assertOk()->assertJsonPath('data.message', 'Deleted 1 bulk post');
    });
});

describe('refusals', function () {
    it('refuses guests', function () {
        auth('admin')->logout();
        $post = Post::factory()->create();

        runBulkAction('count', [$post->getKey()])->assertUnauthorized();
    });

    it('returns 404 for an unknown key, a resource without bulk actions, and an action the admin may not run', function (string $resource, string $action, string $user) {
        if ($user !== 'editor') {
            actingAs(User::named($user), 'admin');
        }

        $post = Post::factory()->create();

        runBulkAction($action, [$post->getKey()], $resource)->assertNotFound();
    })->with([
        'unknown key' => ['bulk-posts', 'missing', 'editor'],
        'no bulk actions' => ['posts', 'delete', 'editor'],
        'canRun refuses' => ['bulk-posts', 'secret', 'viewer'],
    ]);

    it('refuses the whole selection when one record refuses the ability', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create();

        runBulkAction('delete', [$post->getKey()])->assertForbidden();

        assertDatabaseCount('posts', 1);
    });

    it('runs nothing when any selected record refuses', function () {
        [$open, $locked] = Post::factory()->count(2)->create(['views' => 5]);
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => ($arguments[0] ?? null) instanceof Post && $arguments[0]->is($locked) ? false : null);

        runBulkAction('reset-views', [$open->getKey(), $locked->getKey()])->assertForbidden();

        expect(BulkPostResource::$ran)->toBe([])
            ->and($open->fresh()?->getAttribute('views'))->toBe(5);
    });

    it('refuses records outside the query or missing', function (Closure $key) {
        $post = Post::factory()->create();

        runBulkAction('delete', [$post->getKey(), $key()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ids' => 'Some selected records no longer exist']);

        assertDatabaseHas('posts', ['id' => $post->getKey()]);
    })->with([
        'outside the query' => [fn () => Post::factory()->create(['title' => 'Hidden'])->getKey()],
        'missing' => [fn () => 999],
    ]);

    it('validates the selected keys', function (mixed $ids, string $errorKey) {
        postJson(route('admin.api.bulk-actions.run', ['bulk-posts', 'count']), ['ids' => $ids])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);
    })->with([
        'none' => [[], 'ids'],
        'not a list' => ['1', 'ids'],
        'repeated' => [[1, 1], 'ids.0'],
        'nested' => [[[1]], 'ids.0'],
    ]);

    it('refuses more keys than the largest page size', function () {
        config(['admin.pagination' => ['per_page' => 2, 'per_page_options' => [2]]]);

        runBulkAction('count', [1, 2, 3])->assertUnprocessable()->assertJsonValidationErrors('ids');
    });

    it('returns 403 when the list itself is refused', function () {
        Gate::policy(Post::class, DenyingListPolicy::class);
        $post = Post::factory()->create();

        runBulkAction('count', [$post->getKey()])->assertForbidden();
    });
});

it('keeps the plain post resource without bulk actions', function () {
    expect((new PostResource)->bulkActions())->toBe([]);
});

class DenyingListPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}
