<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\MorphTo;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Comment;
use WebtopUs\Admin\Tests\Fixtures\CommentResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureCatalog();
    Gate::policy(Comment::class, OpenPolicy::class);
    Admin::resources([CommentResource::class]);
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    Relation::morphMap([], false);
});

function commentOn(?Model $commentable, string $body = 'Nice'): Comment
{
    $comment = new Comment(['body' => $body]);
    $commentable === null ? $comment->commentable()->dissociate() : $comment->commentable()->associate($commentable);
    $comment->save();

    return $comment;
}

describe('reading', function () {
    it('sends the type resource and key, with the related title', function () {
        $post = Post::factory()->create(['title' => 'Hello']);
        $comment = commentOn($post);

        getJson(route('admin.api.records.show', ['comments', $comment]))
            ->assertOk()
            ->assertJsonPath('data.fields.commentable', ['type' => 'posts', 'id' => $post->getKey()])
            ->assertJsonPath('data.labels.commentable', 'Hello');

        getJson(route('admin.api.records.index', 'comments'))->assertJsonPath('data.0.labels.commentable', 'Hello');
    });

    it('sends null for a record that belongs to nothing', function () {
        $comment = commentOn(null);

        getJson(route('admin.api.records.show', ['comments', $comment]))
            ->assertJsonPath('data.fields.commentable', null)
            ->assertJsonPath('data.labels', []);
    });

    it('reads morph map aliases', function () {
        Relation::morphMap(['category' => Category::class]);
        $category = Category::query()->create(['name' => 'Lighting']);
        $comment = commentOn($category);

        expect(DB::table('comments')->value('commentable_type'))->toBe('category');

        getJson(route('admin.api.records.show', ['comments', $comment]))
            ->assertJsonPath('data.fields.commentable', ['type' => 'categories', 'id' => $category->getKey()])
            ->assertJsonPath('data.labels.commentable', 'Lighting');
    });

    it('sends a null type for a stored type that is not one of its types', function () {
        $comment = commentOn(null);
        DB::table('comments')->update(['commentable_type' => 'App\\Models\\Gone', 'commentable_id' => 4]);

        getJson(route('admin.api.records.show', ['comments', $comment]))
            ->assertJsonPath('data.fields.commentable', ['type' => null, 'id' => 4])
            ->assertJsonPath('data.labels', []);
    });

    it('describes its types in order', function () {
        $definition = collect(getJson(route('admin.api.resources.show', 'comments'))->json('data.fields'))->firstWhere('attribute', 'commentable');

        expect($definition['component'])->toBe('morph-to')
            ->and($definition['meta'])->toBe(['types' => [['key' => 'posts', 'label' => 'Post'], ['key' => 'categories', 'label' => 'Category']]])
            ->and($definition['sortable'])->toBeFalse();
    });
});

describe('writing', function () {
    it('saves the chosen type and record, and clears both with null', function () {
        $category = Category::query()->create(['name' => 'Lighting']);

        $id = postJson(route('admin.api.records.store', 'comments'), ['body' => 'Nice', 'commentable' => ['type' => 'categories', 'id' => $category->getKey()]])
            ->assertCreated()
            ->json('data.id');

        expect(DB::table('comments')->first(['commentable_type', 'commentable_id']))->toEqual((object) ['commentable_type' => Category::class, 'commentable_id' => $category->getKey()]);

        putJson(route('admin.api.records.update', ['comments', $id]), ['body' => 'Nice', 'commentable' => null])->assertOk();

        expect(DB::table('comments')->first(['commentable_type', 'commentable_id']))->toEqual((object) ['commentable_type' => null, 'commentable_id' => null]);
    });

    it('stores the morph map alias', function () {
        Relation::morphMap(['post' => Post::class]);
        $post = Post::factory()->create();

        postJson(route('admin.api.records.store', 'comments'), ['body' => 'Nice', 'commentable' => ['type' => 'posts', 'id' => $post->getKey()]])->assertCreated();

        expect(DB::table('comments')->value('commentable_type'))->toBe('post');
    });

    it('refuses unknown types, missing records and records outside the type resource query', function (Closure $value) {
        postJson(route('admin.api.records.store', 'comments'), ['body' => 'Nice', 'commentable' => $value()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('commentable');
    })->with([
        'unknown type' => fn () => fn () => ['type' => 'users', 'id' => 1],
        'missing record' => fn () => fn () => ['type' => 'posts', 'id' => 999],
        'archived post' => fn () => fn () => ['type' => 'posts', 'id' => Post::factory()->create(['is_archived' => true])->getKey()],
        'hidden category' => fn () => fn () => ['type' => 'categories', 'id' => Category::query()->create(['name' => 'Secret', 'is_hidden' => true])->getKey()],
        'no key' => fn () => fn () => ['type' => 'posts'],
        'not a pair' => fn () => fn () => 'posts',
    ]);

    it('is edited inline like a form field', function () {
        $comment = commentOn(null);
        $post = Post::factory()->create(['title' => 'Hello']);

        patchJson(route('admin.api.records.fields.update', ['comments', $comment, 'commentable']), ['commentable' => ['type' => 'posts', 'id' => $post->getKey()]])
            ->assertOk()
            ->assertJsonPath('data.labels.commentable', 'Hello');
    });
});

describe('options', function () {
    it('lists the records of the chosen type through its resource', function () {
        Post::factory()->create(['title' => 'Shown']);
        Post::factory()->create(['title' => 'Archived', 'is_archived' => true]);
        Category::query()->create(['name' => 'Lighting']);

        getJson(route('admin.api.fields.options', ['comments', 'commentable', 'type' => 'posts']))
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Shown']);

        getJson(route('admin.api.fields.options', ['comments', 'commentable', 'type' => 'categories', 'search' => 'Light']))
            ->assertJsonPath('data.*.title', ['Lighting']);
    });

    it('needs a known type, and refuses one for other relationship fields', function () {
        getJson(route('admin.api.fields.options', ['comments', 'commentable']))->assertUnprocessable()->assertJsonValidationErrors('type');
        getJson(route('admin.api.fields.options', ['comments', 'commentable', 'type' => 'users']))->assertUnprocessable()->assertJsonValidationErrors('type');
        getJson(route('admin.api.fields.options', ['comments', 'body', 'type' => 'posts']))->assertNotFound();
    });
});

describe('configuration', function () {
    it('exports the type and the title', function () {
        $comment = commentOn(Post::factory()->create(['title' => 'Hello']));

        expect(MorphTo::make('Commentable')->types([PostResource::class])->exportValue($comment->load('commentable')))->toBe('Post · Hello')
            ->and(MorphTo::make('Commentable')->types([PostResource::class])->exportValue(commentOn(null)))->toBeNull();
    });

    it('needs types', function () {
        MorphTo::make('Commentable')->typeResources();
    })->throws(LogicException::class, 'needs ->types([ExampleResource::class])');

    it('refuses an empty type list', function () {
        MorphTo::make('Commentable')->types([]);
    })->throws(InvalidArgumentException::class);

    it('throws for a relationship that is not a MorphTo', function () {
        MorphTo::make('Post')->types([PostResource::class])->resolve(new Comment);
    })->throws(LogicException::class, 'The [post] method on '.Comment::class.' must return a MorphTo relationship.');

    it('finds the type resource of a class name, an alias, or nothing', function () {
        $field = MorphTo::make('Commentable')->types([PostResource::class, CategoryResource::class]);
        Relation::morphMap(['category' => Category::class]);

        expect($field->resourceForMorphType(Post::class))->toBeInstanceOf(PostResource::class)
            ->and($field->resourceForMorphType('category'))->toBeInstanceOf(CategoryResource::class)
            ->and($field->resourceForMorphType(null))->toBeNull()
            ->and($field->resourceForMorphType('App\\Models\\Gone'))->toBeNull();
    });
});
