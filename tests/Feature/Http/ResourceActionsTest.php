<?php

use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\RestrictedPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([RestrictedPostResource::class]);
    RestrictedPostResource::$denied = [];
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    RestrictedPostResource::$denied = [];
});

it('allows everything the policy allows by default', function () {
    $post = Post::factory()->create();

    getJson(route('admin.api.records.index', 'restricted-posts'))
        ->assertJsonPath('data.0.abilities', ['view' => true, 'update' => true, 'delete' => true, 'restore' => false, 'force_delete' => false, 'duplicate' => false, 'audit' => false]);

    getJson(route('admin.api.resources.show', 'restricted-posts'))->assertJsonPath('data.abilities.create', true);
    getJson(route('admin.api.records.show', ['restricted-posts', $post]))->assertOk();
});

it('reports a denied action to the frontend', function (RecordAction $action, string $ability) {
    RestrictedPostResource::$denied = [$action];
    Post::factory()->create();

    getJson(route('admin.api.records.index', 'restricted-posts'))
        ->assertOk()
        ->assertJsonPath("data.0.abilities.{$ability}", false);
})->with([
    'view' => [RecordAction::View, 'view'],
    'update' => [RecordAction::Update, 'update'],
    'delete' => [RecordAction::Delete, 'delete'],
]);

it('reports denied creation to the frontend', function () {
    RestrictedPostResource::$denied = [RecordAction::Create];

    getJson(route('admin.api.resources.show', 'restricted-posts'))->assertJsonPath('data.abilities.create', false);
});

it('keeps other actions when one is denied', function () {
    RestrictedPostResource::$denied = [RecordAction::Delete];
    Post::factory()->create();

    getJson(route('admin.api.records.index', 'restricted-posts'))
        ->assertJsonPath('data.0.abilities', ['view' => true, 'update' => true, 'delete' => false, 'restore' => false, 'force_delete' => false, 'duplicate' => false, 'audit' => false]);
});

it('returns 403 for denied creation and writes nothing', function () {
    RestrictedPostResource::$denied = [RecordAction::Create];

    postJson(route('admin.api.records.store', 'restricted-posts'), ['title' => 'New', 'slug' => 'new'])->assertForbidden();

    assertDatabaseCount('posts', 0);
});

it('returns 403 for a denied update and changes nothing', function () {
    RestrictedPostResource::$denied = [RecordAction::Update];
    $post = Post::factory()->create(['title' => 'Original']);

    putJson(route('admin.api.records.update', ['restricted-posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])
        ->assertForbidden();

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'Original']);
});

it('returns 403 for the edit form values when update is denied', function () {
    RestrictedPostResource::$denied = [RecordAction::Update];
    $post = Post::factory()->create();

    getJson(route('admin.api.records.edit', ['restricted-posts', $post]))->assertForbidden();
});

it('returns 403 for a denied delete and keeps the record', function () {
    RestrictedPostResource::$denied = [RecordAction::Delete];
    $post = Post::factory()->create();

    deleteJson(route('admin.api.records.destroy', ['restricted-posts', $post]))->assertForbidden();

    assertDatabaseHas('posts', ['id' => $post->getKey()]);
});

it('returns 403 for a denied view', function () {
    RestrictedPostResource::$denied = [RecordAction::View];
    $post = Post::factory()->create();

    getJson(route('admin.api.records.show', ['restricted-posts', $post]))->assertForbidden();
});

it('still applies the policy to actions that are not denied', function () {
    actingAs(User::named('viewer'), 'admin');
    RestrictedPostResource::$denied = [RecordAction::Delete];
    $post = Post::factory()->create();

    getJson(route('admin.api.records.index', 'restricted-posts'))
        ->assertJsonPath('data.0.abilities.update', false);

    putJson(route('admin.api.records.update', ['restricted-posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])
        ->assertForbidden();
});
