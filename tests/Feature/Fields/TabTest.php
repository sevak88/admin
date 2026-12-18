<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostPolicy;
use WebtopUs\Admin\Tests\Fixtures\TabbedPostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Post::class, PostPolicy::class);
    Admin::resources([TabbedPostResource::class]);

    actingAs(User::named('editor'), 'admin');
});

it('sends the tabs in order, and the tab of each field', function () {
    $definition = getJson(route('admin.api.resources.show', 'tabbed-posts'))->assertOk()->json('data');

    expect($definition['tabs'])->toBe([
        ['key' => 'content', 'label' => 'Content'],
        ['key' => 'seo', 'label' => 'Search engines'],
    ])->and(array_column($definition['fields'], 'tab', 'attribute'))->toBe([
        'title' => null,
        'slug' => null,
        'body' => 'content',
        'views' => 'seo',
        'draft_token' => 'seo',
    ]);
});

it('validates and writes fields inside tabs', function () {
    postJson(route('admin.api.records.store', 'tabbed-posts'), ['title' => 'Hello', 'slug' => 'hello'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    postJson(route('admin.api.records.store', 'tabbed-posts'), [
        'title' => 'Hello',
        'slug' => 'hello',
        'body' => 'In a tab',
        'draft_token' => 'secret',
    ])->assertCreated()
        ->assertJsonPath('data.fields.body', 'In a tab')
        ->assertJsonMissingPath('data.fields.draft_token');

    assertDatabaseHas('posts', ['slug' => 'hello', 'body' => 'In a tab', 'draft_token' => 'secret']);
});

it('searches and sorts fields inside tabs', function () {
    Post::factory()->create(['title' => 'First', 'body' => 'apples', 'views' => 5]);
    Post::factory()->create(['title' => 'Second', 'body' => 'pears', 'views' => 1]);

    getJson(route('admin.api.records.index', ['tabbed-posts', 'search' => 'pears']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Second');

    getJson(route('admin.api.records.index', ['tabbed-posts', 'sort' => 'views', 'direction' => 'asc']))
        ->assertJsonPath('data.0.title', 'Second');
});

it('finds a field inside a tab by its attribute', function () {
    expect((new TabbedPostResource)->field('views')?->tabKey())->toBe('seo');
});

it('refuses two tabs with the same key', function () {
    $resource = new class extends Resource
    {
        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return [Tab::make('Content', [Text::make('Title')]), Tab::make('Other', [Text::make('Body')])->key('content')];
        }
    };

    $resource->flatFields();
})->throws(LogicException::class, 'two tabs with the key [content]');

it('refuses a field listed twice', function () {
    $resource = new class extends Resource
    {
        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return [Text::make('Title'), Tab::make('Content', [Text::make('Title')])];
        }
    };

    $resource->flatFields();
})->throws(LogicException::class, '[title] field more than once');

it('refuses a tab inside a tab', function () {
    Tab::make('Outer', [Tab::make('Inner', [Text::make('Title')])]);
})->throws(InvalidArgumentException::class, 'Tabs cannot be nested');
