<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\MorphMany;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Comment;
use WebtopUs\Admin\Tests\Fixtures\CommentedPostResource;
use WebtopUs\Admin\Tests\Fixtures\CommentResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureCatalog();
    Gate::policy(Comment::class, OpenPolicy::class);
    Admin::resources([CommentedPostResource::class, CommentResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function commentFor(?Model $commentable, string $body): Comment
{
    $comment = new Comment(['body' => $body]);
    $commentable === null ? $comment->commentable()->dissociate() : $comment->commentable()->associate($commentable);
    $comment->save();

    return $comment;
}

/**
 * A post and a category with the same key, so a missing type check would mix their comments.
 *
 * @return array{0: Post, 1: Category}
 */
function postAndCategoryWithOneKey(): array
{
    $post = Post::factory()->create(['title' => 'Hello']);
    $category = Category::query()->create(['id' => $post->getKey(), 'name' => 'Lighting']);

    return [$post, $category];
}

function postComments(Post $post, string $suffix = '', array $query = []): TestResponse
{
    return getJson(route('admin.api.records.related'.$suffix, ['commented-posts', $post, 'comments', ...$query]));
}

it('lists only the comments of this parent and type', function () {
    [$post, $category] = postAndCategoryWithOneKey();
    commentFor($post, 'On the post');
    commentFor($category, 'On the category');
    commentFor(null, 'On nothing');

    postComments($post)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.fields.body', 'On the post');
});

it('names the MorphTo field and the type the create form starts with', function () {
    $definition = collect(getJson(route('admin.api.resources.show', 'commented-posts'))->json('data.fields'))->firstWhere('attribute', 'comments');

    expect($definition['component'])->toBe('morph-many')
        ->and($definition['meta'])->toBe([
            'panel' => true,
            'resource' => 'comments',
            'inverse' => 'commentable',
            'attachable' => true,
            'detachable' => true,
            'inverse_type' => 'posts',
        ]);
});

it('offers comments of other parents and types, but not this parent own', function () {
    [$post, $category] = postAndCategoryWithOneKey();
    commentFor($post, 'Mine');
    commentFor($category, 'Same key, other type');
    commentFor(Post::factory()->create(['title' => 'Other']), 'Other post');
    commentFor(null, 'Loose');

    $options = collect(postComments($post, '.attachable')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();

    expect($options)->toBe(['Loose', 'Other post (moves from Other)', 'Same key, other type']);
});

it('attaches a comment by setting both columns, and detaches it by clearing both', function () {
    [$post, $category] = postAndCategoryWithOneKey();
    $comment = commentFor($category, 'Moved');

    postJson(route('admin.api.records.related.attach', ['commented-posts', $post, 'comments']), ['key' => $comment->getKey()])->assertNoContent();

    expect(DB::table('comments')->where('id', $comment->getKey())->first(['commentable_type', 'commentable_id']))
        ->toEqual((object) ['commentable_type' => Post::class, 'commentable_id' => $post->getKey()]);

    deleteJson(route('admin.api.records.related.detach', ['commented-posts', $post, 'comments', $comment->getKey()]))->assertNoContent();

    expect(DB::table('comments')->where('id', $comment->getKey())->first(['commentable_type', 'commentable_id']))
        ->toEqual((object) ['commentable_type' => null, 'commentable_id' => null]);
});

it('refuses to detach a comment of the same key but another type', function () {
    [$post, $category] = postAndCategoryWithOneKey();
    $comment = commentFor($category, 'Not yours');

    deleteJson(route('admin.api.records.related.detach', ['commented-posts', $post, 'comments', $comment->getKey()]))->assertNotFound();

    expect(DB::table('comments')->value('commentable_type'))->toBe(Category::class);
});

it('has no inverse when the related resource has no MorphTo field for the parent', function () {
    $field = MorphMany::make('Comments')->resource(CategoryResource::class)->forResource(new CommentedPostResource);

    expect($field->meta()['inverse'])->toBeNull()
        ->and($field->meta()['inverse_type'])->toBeNull();
});

it('throws for a relationship that is not a MorphMany, and HasMany throws for a MorphMany', function () {
    expect(fn () => MorphMany::make('Accessories')->resource(CommentResource::class)->forResource(new CommentedPostResource)->relatedQuery(new Category))
        ->toThrow(LogicException::class, 'must return a MorphMany relationship.')
        ->and(fn () => HasMany::make('Comments')->resource(CommentResource::class)->forResource(new CommentedPostResource)->relatedQuery(Post::factory()->create()))
        ->toThrow(LogicException::class, 'must return a HasMany relationship.');
});
