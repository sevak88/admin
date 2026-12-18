<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Gallery;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Tests\Fixtures\Article;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\InlineArticleResource;
use WebtopUs\Admin\Tests\Fixtures\InlinePostResource;
use WebtopUs\Admin\Tests\Fixtures\InlineProductResource;
use WebtopUs\Admin\Tests\Fixtures\MisconfiguredInlineResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

beforeEach(function () {
    configureCatalog();
    Admin::resources([InlinePostResource::class, InlineProductResource::class]);
    InlinePostResource::$denied = [];
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    InlinePostResource::$denied = [];
});

function inlineProduct(array $attributes = []): Product
{
    return Product::query()->create([
        'name' => 'Lamp',
        'description' => 'Warm light',
        'price' => '10.00',
        'in_stock' => false,
        'status' => 'draft',
        ...$attributes,
    ]);
}

it('marks inline-editable columns in the definition', function () {
    $columns = collect(getJson(route('admin.api.resources.show', 'inline-products'))->assertOk()->json('data.columns'));

    expect($columns->pluck('inline_editable', 'attribute')->all())->toBe([
        'name' => true,
        'price' => true,
        'in_stock' => true,
        'status' => true,
        'category' => true,
        'description' => false,
    ]);
});

it('marks no column without inlineEditable', function () {
    $columns = collect(getJson(route('admin.api.resources.show', 'posts'))->json('data.columns'));

    expect($columns->pluck('inline_editable')->unique()->all())->toBe([false]);
});

it('refuses a column whose field is not writable on the edit form', function () {
    $this->withoutExceptionHandling();
    Admin::resources([MisconfiguredInlineResource::class]);

    getJson(route('admin.api.resources.show', 'misconfigured-posts'));
})->throws(LogicException::class, 'marks the [views] column inline editable');

it('refuses inline editing on fields that do not fit a cell', function (string $class) {
    $class::make('Value')->inlineEditable();
})->with([RichText::class, Password::class, Gallery::class])->throws(LogicException::class, 'cannot be edited inline');

it('returns the current value of a column', function () {
    $post = Post::factory()->create(['title' => 'First']);

    getJson(route('admin.api.records.fields.show', ['inline-posts', $post, 'title']))
        ->assertOk()
        ->assertExactJson(['data' => ['value' => 'First', 'label' => null]]);
});

it('returns the label of a relationship column', function () {
    $category = Category::query()->create(['name' => 'Lighting', 'is_hidden' => false]);
    $product = inlineProduct(['category_id' => $category->getKey()]);

    getJson(route('admin.api.records.fields.show', ['inline-products', $product, 'category']))
        ->assertOk()
        ->assertJsonPath('data.value', $category->getKey())
        ->assertJsonPath('data.label', 'Lighting');
});

it('saves one column and leaves the others unchanged', function () {
    $post = Post::factory()->create(['title' => 'First', 'body' => 'Body text']);

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('data.fields.title', 'Renamed')
        ->assertJsonPath('data.abilities.update', true);

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'Renamed', 'body' => 'Body text', 'slug' => $post->getAttribute('slug')]);
});

it('returns the record in the list shape', function () {
    $post = Post::factory()->create();

    $response = patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])->assertOk();

    expect(array_keys($response->json('data.fields')))->toBe(['title', 'slug', 'views']);
});

it('runs only the edited field rules', function () {
    $post = Post::factory()->create();

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title'])
        ->assertJsonMissingValidationErrors(['slug']);
});

it('passes the record to rule closures', function () {
    $post = Post::factory()->create(['slug' => 'mine']);
    Post::factory()->create(['slug' => 'taken']);

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'slug']), ['slug' => 'mine'])->assertOk();
    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'slug']), ['slug' => 'taken'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('requires the value to be sent', function () {
    $post = Post::factory()->create(['title' => 'First']);

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'First']);
});

it('ignores other submitted attributes', function () {
    $post = Post::factory()->create(['views' => 3]);

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed', 'views' => 99, 'body' => 'Changed'])
        ->assertOk();

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'views' => 3, 'body' => $post->getAttribute('body')]);
});

it('returns 404 for a column that is not inline editable', function (string $attribute) {
    $post = Post::factory()->create();

    getJson(route('admin.api.records.fields.show', ['inline-posts', $post, $attribute]))->assertNotFound();
    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, $attribute]), [$attribute => 'x'])->assertNotFound();
})->with(['views', 'body', 'draft_token', 'missing']);

it('returns 404 on a resource without inline editing', function () {
    $post = Post::factory()->create();

    patchJson(route('admin.api.records.fields.update', ['posts', $post, 'title']), ['title' => 'Renamed'])->assertNotFound();
});

it('returns 404 for a record outside the resource query', function () {
    $post = Post::factory()->create(['is_archived' => true]);

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])->assertNotFound();
});

it('returns 403 without the update ability', function () {
    actingAs(User::named('viewer'), 'admin');
    $post = Post::factory()->create(['title' => 'First']);

    getJson(route('admin.api.records.fields.show', ['inline-posts', $post, 'title']))->assertForbidden();
    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])->assertForbidden();

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'First']);
});

it('returns 403 when updating is denied', function () {
    InlinePostResource::$denied = [RecordAction::Update];
    $post = Post::factory()->create();

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])->assertForbidden();
});

it('returns 401 for guests', function () {
    $post = Post::factory()->create();
    auth('admin')->logout();

    patchJson(route('admin.api.records.fields.update', ['inline-posts', $post, 'title']), ['title' => 'Renamed'])->assertUnauthorized();
});

it('writes through the field in fields() rather than the column', function () {
    $product = inlineProduct();

    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'name']), ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'price']), ['price' => 5000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price']);
});

it('saves booleans, selects and numbers', function () {
    $product = inlineProduct();

    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'in_stock']), ['in_stock' => true])
        ->assertOk()
        ->assertJsonPath('data.fields.in_stock', true);
    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'status']), ['status' => 'live'])
        ->assertOk()
        ->assertJsonPath('data.fields.status', 'live');
    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'status']), ['status' => 'gone'])
        ->assertUnprocessable();

    assertDatabaseHas('products', ['id' => $product->getKey(), 'in_stock' => true, 'status' => 'live']);
});

it('saves a relationship and returns its new label', function () {
    $category = Category::query()->create(['name' => 'Lighting', 'is_hidden' => false]);
    $product = inlineProduct();

    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'category']), ['category' => $category->getKey()])
        ->assertOk()
        ->assertJsonPath('data.fields.category', $category->getKey())
        ->assertJsonPath('data.labels.category', 'Lighting');
});

it('refuses a related record outside the related scope', function () {
    $hidden = Category::query()->create(['name' => 'Hidden', 'is_hidden' => true]);
    $product = inlineProduct();

    patchJson(route('admin.api.records.fields.update', ['inline-products', $product, 'category']), ['category' => $hidden->getKey()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category']);
});

it('saves one language of a translatable column and keeps the others', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);
    Gate::policy(Article::class, OpenPolicy::class);
    Admin::resources([InlineArticleResource::class]);

    $article = new Article;
    $article->setAttribute('title', ['en' => 'Hello', 'hy' => 'Barev']);
    $article->save();

    patchJson(route('admin.api.records.fields.update', ['inline-articles', $article, 'title']), ['title' => ['en' => 'Hello', 'hy' => 'Barev dzez']])
        ->assertOk()
        ->assertJsonPath('data.fields.title', ['en' => 'Hello', 'hy' => 'Barev dzez']);

    patchJson(route('admin.api.records.fields.update', ['inline-articles', $article, 'title']), ['title' => ['en' => '', 'hy' => 'Barev']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.en']);
});
