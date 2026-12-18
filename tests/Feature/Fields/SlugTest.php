<?php

use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\SluggedPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([SluggedPostResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function slugFor(string $text, ?Post $record = null): string
{
    return getJson(route('admin.api.fields.slug', ['slugged-posts', 'slug', 'text' => $text, 'record' => $record?->getKey()]))
        ->assertOk()
        ->json('data.slug');
}

it('turns text into a slug the way Str::slug does, in any script', function (string $text, string $slug) {
    expect(slugFor($text))->toBe($slug);
})->with([
    'plain' => ['Hello World', 'hello-world'],
    'punctuation' => ['  What’s new? (2026) ', 'whats-new-2026'],
    'accents' => ['Crème brûlée', 'creme-brulee'],
    'cyrillic' => ['Привет мир', 'privet-mir'],
    'empty' => ['', ''],
]);

it('suggests a free slug when the field is unique, counting hidden records too', function () {
    Post::query()->forceCreate(['title' => 'Hello', 'slug' => 'hello']);
    Post::query()->forceCreate(['title' => 'Hello', 'slug' => 'hello-2', 'is_archived' => true]);

    expect(slugFor('Hello'))->toBe('hello-3');
});

it('keeps the edited record its own slug', function () {
    $post = Post::query()->forceCreate(['title' => 'Hello', 'slug' => 'hello']);

    expect(slugFor('Hello', $post))->toBe('hello');
});

it('refuses slugs that are taken or badly formed', function (string $slug) {
    Post::query()->forceCreate(['title' => 'Taken', 'slug' => 'taken']);

    postJson(route('admin.api.records.store', 'slugged-posts'), ['title' => 'New', 'slug' => $slug])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('slug');
})->with(['taken' => 'taken', 'uppercase' => 'Hello', 'spaces' => 'hello world', 'double hyphen' => 'hello--world', 'trailing hyphen' => 'hello-', 'unicode' => 'привет']);

it('saves a valid slug and lets a record keep its own on update', function () {
    $response = postJson(route('admin.api.records.store', 'slugged-posts'), ['title' => 'Hello', 'slug' => 'hello-world-2'])->assertCreated();
    $post = Post::query()->findOrFail($response->json('data.id'));

    putJson(route('admin.api.records.update', ['slugged-posts', $post]), ['title' => 'Hello again', 'slug' => 'hello-world-2'])->assertOk();
});

it('authorizes suggestions like the form, and only for slug fields', function () {
    getJson(route('admin.api.fields.slug', ['slugged-posts', 'title', 'text' => 'x']))->assertNotFound();

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.fields.slug', ['slugged-posts', 'slug', 'text' => 'x']))->assertForbidden();
});

it('refuses suggestions for records outside the resource scope', function () {
    $archived = Post::query()->forceCreate(['title' => 'Old', 'slug' => 'old', 'is_archived' => true]);

    getJson(route('admin.api.fields.slug', ['slugged-posts', 'slug', 'text' => 'x', 'record' => $archived->getKey()]))->assertNotFound();
});

it('sends its source field and the main locale to the frontend', function () {
    getJson(route('admin.api.resources.show', 'slugged-posts'))
        ->assertJsonPath('data.fields.1.component', 'slug')
        ->assertJsonPath('data.fields.1.meta.from', 'title')
        ->assertJsonPath('data.fields.1.meta.main_locale', 'en');
});

it('cannot be both unique and translatable', function () {
    expect(fn () => Slug::make('Slug')->unique()->translatable())->toThrow(LogicException::class)
        ->and(fn () => Slug::make('Slug')->translatable()->unique())->toThrow(LogicException::class)
        ->and(Slug::make('Slug')->translatable()->isTranslatable())->toBeTrue();
});

it('adds no unique rule unless asked', function () {
    $rules = Slug::make('Slug')->rulesFor(FieldContext::Create);

    expect(collect($rules)->filter(fn (mixed $rule): bool => ! is_string($rule)))->toBeEmpty();
});
