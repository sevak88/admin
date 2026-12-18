<?php

use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\SecretPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([SecretPostResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function updateSecretPost(Post $post, mixed $token): TestResponse
{
    return putJson(route('admin.api.records.update', ['secret-posts', $post]), [
        'title' => $post->getAttribute('title'),
        'slug' => $post->getAttribute('slug'),
        'draft_token' => $token,
    ]);
}

it('stores the value as typed', function () {
    postJson(route('admin.api.records.store', 'secret-posts'), ['title' => 'One', 'slug' => 'one', 'draft_token' => 'tok-123'])->assertCreated();

    assertDatabaseHas('posts', ['slug' => 'one', 'draft_token' => 'tok-123']);
});

it('never sends the value to the browser, only whether it is set', function (string $route) {
    $post = Post::factory()->create(['draft_token' => 'tok-secret']);

    $response = getJson(route($route, $route === 'admin.api.records.index' ? 'secret-posts' : ['secret-posts', $post]))->assertOk();
    $record = $route === 'admin.api.records.index' ? $response->json('data.0') : $response->json('data');

    expect($record['fields']['draft_token'])->toBeNull()
        ->and($record['labels']['draft_token'])->toBe('Set')
        ->and($response->getContent())->not->toContain('tok-secret');
})->with(['admin.api.records.index', 'admin.api.records.show', 'admin.api.records.edit']);

it('reports an empty value as not set', function () {
    $post = Post::factory()->create(['draft_token' => null]);

    getJson(route('admin.api.records.show', ['secret-posts', $post]))->assertJsonPath('data.labels.draft_token', 'Not set');
});

it('keeps the stored value when the input is empty', function (mixed $empty) {
    $post = Post::factory()->create(['draft_token' => 'tok-keep']);

    updateSecretPost($post, $empty)->assertOk();

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'draft_token' => 'tok-keep']);
})->with([null, '']);

it('replaces the stored value', function () {
    $post = Post::factory()->create(['draft_token' => 'tok-old']);

    updateSecretPost($post, 'tok-new')->assertOk();

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'draft_token' => 'tok-new']);
});

it('removes the stored value when a clearable field sends clear', function () {
    $post = Post::factory()->create(['draft_token' => 'tok-old']);

    updateSecretPost($post, Secret::CLEAR)->assertOk()->assertJsonPath('data.labels.draft_token', 'Not set');

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'draft_token' => null]);
});

it('refuses clear on a field that is not clearable', function () {
    $field = Secret::make('Token');

    expect(validator(['token' => Secret::CLEAR], $field->validationRules(FieldContext::Update))->fails())->toBeTrue()
        ->and(validator(['token' => Secret::CLEAR], $field->clearable()->validationRules(FieldContext::Update))->fails())->toBeFalse();
});

it('refuses other values and applies its own rules', function (mixed $value) {
    $post = Post::factory()->create(['draft_token' => 'tok-old']);

    updateSecretPost($post, $value)->assertUnprocessable()->assertJsonValidationErrors('draft_token');

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'draft_token' => 'tok-old']);
})->with([[['clear' => false]], [123], [str_repeat('x', 65)]]);

it('cannot be sorted, searched, translated or edited inline', function () {
    $field = Secret::make('Token');

    expect($field->isSortable())->toBeFalse()
        ->and($field->isSearchable())->toBeFalse()
        ->and($field->supportsInlineEditing())->toBeFalse()
        ->and(fn () => $field->translatable())->toThrow(LogicException::class);
});
