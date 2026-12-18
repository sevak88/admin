<?php

use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\ColumnsPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([ColumnsPostResource::class]);
    actingAs(User::named('editor'), 'admin');
});

it('sends the columns in order', function () {
    $response = getJson(route('admin.api.resources.show', 'column-posts'))->assertOk();

    expect(collect($response->json('data.columns'))->pluck('attribute')->all())
        ->toBe(['views', 'slug', 'internal_notes']);
});

it('keeps the fields separate from the columns', function () {
    $response = getJson(route('admin.api.resources.show', 'column-posts'));

    expect(collect($response->json('data.fields'))->pluck('attribute')->all())
        ->toBe(['title', 'slug', 'body', 'views', 'draft_token']);
});

it('falls back to index fields without a columns method', function () {
    $response = getJson(route('admin.api.resources.show', 'posts'));

    expect(collect($response->json('data.columns'))->pluck('attribute')->all())->toBe(['title', 'views']);
});

it('returns only the columns in list records', function () {
    $post = Post::factory()->create(['title' => 'Hidden from list', 'views' => 3, 'internal_notes' => 'note']);

    getJson(route('admin.api.records.index', 'column-posts'))
        ->assertOk()
        ->assertJsonPath('data.0.fields', ['views' => 3, 'slug' => $post->getAttribute('slug'), 'internal_notes' => 'note']);
});

it('shows a column even when it is hidden from the index', function () {
    Post::factory()->create(['slug' => 'visible-slug']);

    getJson(route('admin.api.records.index', 'column-posts'))
        ->assertJsonPath('data.0.fields.slug', 'visible-slug');
});

it('does not change the detail fields', function () {
    $post = Post::factory()->create();

    getJson(route('admin.api.records.show', ['column-posts', $post]))
        ->assertOk()
        ->assertJsonPath('data.fields.title', $post->getAttribute('title'))
        ->assertJsonMissingPath('data.fields.internal_notes');
});

it('never writes an attribute listed only as a column', function () {
    postJson(route('admin.api.records.store', 'column-posts'), [
        'title' => 'New',
        'slug' => 'new',
        'internal_notes' => 'injected',
    ])->assertCreated();

    assertDatabaseHas('posts', ['slug' => 'new', 'internal_notes' => null]);
});

it('sorts by a sortable column', function () {
    Post::factory()->create(['views' => 1]);
    Post::factory()->create(['views' => 9]);

    getJson(route('admin.api.records.index', ['column-posts', 'sort' => 'views', 'direction' => 'desc']))
        ->assertOk()
        ->assertJsonPath('data.0.fields.views', 9);
});

it('rejects sorting by a field that is not a column', function () {
    getJson(route('admin.api.records.index', ['column-posts', 'sort' => 'title']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sort');
});

it('searches searchable columns and fields', function () {
    Post::factory()->create(['title' => 'Plain', 'internal_notes' => 'needle']);
    Post::factory()->create(['title' => 'needle in title', 'internal_notes' => 'other']);
    Post::factory()->create(['title' => 'Plain', 'internal_notes' => 'other']);

    getJson(route('admin.api.records.index', ['column-posts', 'search' => 'needle']))
        ->assertJsonCount(2, 'data');
});
