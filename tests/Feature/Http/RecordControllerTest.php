<?php

use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
});

describe('index', function () {
    it('returns only index fields and abilities', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create(['title' => 'First', 'views' => 7]);

        $response = getJson(route('admin.api.records.index', 'posts'))->assertOk();

        $response->assertJsonPath('data.0', [
            'id' => $post->getKey(),
            'title' => 'First',
            'fields' => ['title' => 'First', 'views' => 7],
            'labels' => [],
            'hidden' => [],
            'trashed' => false,
            'deleted_at' => null,
            'abilities' => ['view' => true, 'update' => false, 'delete' => false, 'restore' => false, 'force_delete' => false, 'duplicate' => false, 'audit' => false],
            'actions' => [],
        ]);
        $response->assertJsonPath('meta.total', 1);
    });

    it('does not expose undeclared attributes', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create();

        getJson(route('admin.api.records.index', 'posts'))
            ->assertOk()
            ->assertDontSee('private note');
    });

    it('sorts newest first by default', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create(['title' => 'Older']);
        Post::factory()->create(['title' => 'Newer']);

        getJson(route('admin.api.records.index', 'posts'))
            ->assertJsonPath('data.0.title', 'Newer')
            ->assertJsonPath('data.1.title', 'Older');
    });

    it('sorts by a sortable field in the requested direction', function (string $direction, string $firstTitle) {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create(['title' => 'Alpha']);
        Post::factory()->create(['title' => 'Beta']);

        getJson(route('admin.api.records.index', ['posts', 'sort' => 'title', 'direction' => $direction]))
            ->assertOk()
            ->assertJsonPath('data.0.title', $firstTitle);
    })->with([
        'ascending' => ['asc', 'Alpha'],
        'descending' => ['desc', 'Beta'],
    ]);

    it('keeps pages stable when sorted values tie', function () {
        config(['admin.pagination.per_page_options' => [2]]);
        actingAs(User::named('viewer'), 'admin');
        $posts = Post::factory()->count(3)->create(['title' => 'Same']);

        getJson(route('admin.api.records.index', ['posts', 'sort' => 'title', 'per_page' => 2, 'page' => 2]))
            ->assertJsonPath('data.0.id', $posts->last()->getKey());
    });

    it('rejects sorting that is not allowed', function (array $query, string $errorKey) {
        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.records.index', ['posts', ...$query]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errorKey);
    })->with([
        'undeclared column' => [['sort' => 'internal_notes'], 'sort'],
        'field not sortable' => [['sort' => 'body'], 'sort'],
        'SQL in the column' => [['sort' => 'title; DROP TABLE posts'], 'sort'],
        'SQL in the direction' => [['sort' => 'title', 'direction' => 'asc; DROP TABLE posts'], 'direction'],
    ]);

    it('searches every searchable field', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create(['title' => 'Laravel tips']);
        Post::factory()->create(['title' => 'Other', 'body' => 'All about laravel']);
        Post::factory()->create(['title' => 'Unrelated']);

        getJson(route('admin.api.records.index', ['posts', 'search' => 'laravel']))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });

    it('keeps the base query scope while searching', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create(['title' => 'Match', 'is_archived' => true]);

        getJson(route('admin.api.records.index', ['posts', 'search' => 'Match']))
            ->assertJsonCount(0, 'data');
    });

    it('does not search undeclared attributes', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->create();

        getJson(route('admin.api.records.index', ['posts', 'search' => 'private note']))
            ->assertJsonCount(0, 'data');
    });

    it('paginates and keeps the query string in links', function () {
        config(['admin.pagination.per_page_options' => [2]]);
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->count(3)->create(['title' => 'Match']);

        $response = getJson(route('admin.api.records.index', ['posts', 'search' => 'Match', 'per_page' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.last_page', 2);

        expect($response->json('links.next'))->toContain('search=Match');
    });

    it('uses the configured page size by default', function () {
        config(['admin.pagination.per_page' => 2]);
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->count(3)->create();

        getJson(route('admin.api.records.index', 'posts'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2);
    });

    it('accepts a page size from the options', function () {
        actingAs(User::named('viewer'), 'admin');
        Post::factory()->count(12)->create();

        getJson(route('admin.api.records.index', ['posts', 'per_page' => 10]))
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.last_page', 2);
    });

    it('rejects a page size that is not an option', function (int|string $perPage) {
        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.records.index', ['posts', 'per_page' => $perPage]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    })->with([
        'between options' => [30],
        'above the largest' => [1000],
        'zero' => [0],
        'not a number' => ['all'],
    ]);
});

describe('store', function () {
    it('creates a record and returns it with 201', function () {
        actingAs(User::named('editor'), 'admin');

        postJson(route('admin.api.records.store', 'posts'), ['title' => 'New', 'slug' => 'new', 'body' => 'Text'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'New')
            ->assertJsonPath('data.fields.slug', 'new')
            ->assertJsonPath('data.fields.views', 0);

        assertDatabaseHas('posts', ['title' => 'New', 'slug' => 'new', 'body' => 'Text']);
    });

    it('reports validation errors using field labels', function () {
        actingAs(User::named('editor'), 'admin');

        postJson(route('admin.api.records.store', 'posts'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'title' => 'The Title field is required.',
                'slug' => 'The Slug field is required.',
            ]);

        assertDatabaseCount('posts', 0);
    });

    it('ignores readonly and undeclared keys', function () {
        actingAs(User::named('editor'), 'admin');

        postJson(route('admin.api.records.store', 'posts'), [
            'title' => 'New',
            'slug' => 'new',
            'views' => 999,
            'internal_notes' => 'injected',
            'is_archived' => true,
        ])->assertCreated();

        assertDatabaseHas('posts', ['slug' => 'new', 'views' => 0, 'internal_notes' => null, 'is_archived' => false]);
    });

    it('returns 403 without the create ability', function () {
        actingAs(User::named('viewer'), 'admin');

        postJson(route('admin.api.records.store', 'posts'), ['title' => 'New', 'slug' => 'new'])
            ->assertForbidden();

        assertDatabaseCount('posts', 0);
    });
});

describe('show', function () {
    it('returns detail fields only', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create(['draft_token' => 'secret-token']);

        getJson(route('admin.api.records.show', ['posts', $post]))
            ->assertOk()
            ->assertJsonPath('data.fields.slug', $post->getAttribute('slug'))
            ->assertJsonMissingPath('data.fields.draft_token');
    });

    it('returns 404 for a record outside the base query', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create(['is_archived' => true]);

        getJson(route('admin.api.records.show', ['posts', $post]))->assertNotFound();
    });
});

describe('edit', function () {
    it('returns update fields for the form', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create(['draft_token' => 'secret-token']);

        getJson(route('admin.api.records.edit', ['posts', $post]))
            ->assertOk()
            ->assertJsonPath('data.fields.draft_token', 'secret-token');
    });

    it('returns 403 without the update ability', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create(['draft_token' => 'secret-token']);

        getJson(route('admin.api.records.edit', ['posts', $post]))->assertForbidden();
    });
});

describe('update', function () {
    it('updates a record', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create();

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Changed');

        assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'Changed', 'slug' => 'changed']);
    });

    it('lets a record keep its own unique value', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create(['slug' => 'same']);

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'same'])
            ->assertOk();
    });

    it('rejects a value used by another record', function () {
        actingAs(User::named('editor'), 'admin');
        Post::factory()->create(['slug' => 'taken']);
        $post = Post::factory()->create();

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug' => 'The Slug has already been taken.']);
    });

    it('returns 403 without the update ability', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create(['title' => 'Original']);

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])
            ->assertForbidden();

        assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'Original']);
    });

    it('returns 404 for a record outside the base query', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create(['is_archived' => true]);

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])
            ->assertNotFound();
    });
});

describe('destroy', function () {
    it('deletes a record and returns 204', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create();

        deleteJson(route('admin.api.records.destroy', ['posts', $post]))->assertNoContent();

        assertDatabaseMissing('posts', ['id' => $post->getKey()]);
    });

    it('returns 403 without the delete ability', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create();

        deleteJson(route('admin.api.records.destroy', ['posts', $post]))->assertForbidden();

        assertDatabaseHas('posts', ['id' => $post->getKey()]);
    });
});
