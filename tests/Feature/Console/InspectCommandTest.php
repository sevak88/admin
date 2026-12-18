<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostPolicy;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\RepeatedFilterResource;

use function Pest\Laravel\artisan;

/**
 * @return array<string, mixed>
 */
function inspectJson(array $arguments = []): array
{
    Artisan::call('admin:inspect', ['--json' => true, ...$arguments]);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

it('describes every resource, the dashboard and the config as JSON', function () {
    configureCatalog();

    $description = inspectJson();
    $posts = collect($description['resources'])->firstWhere('uri_key', 'posts');

    expect($description['package']['name'])->toBe('webtop-us/admin')
        ->and($description['config']['path'])->toBe(config('admin.path'))
        ->and(array_column($description['resources'], 'uri_key'))->toContain('posts', 'products', 'categories')
        ->and($posts['policy'])->toBe(PostPolicy::class)
        ->and($posts['built_in'])->toBeFalse()
        ->and($posts['table'])->toBe('posts')
        ->and($posts['sortable'])->toBe(['title', 'views'])
        ->and($description['dashboard'])->toHaveKey('widgets');
});

it('describes the fields an agent needs to write a change', function () {
    configureHostApplication();

    $title = collect(inspectJson(['resource' => 'posts'])['fields'])->firstWhere('attribute', 'title');
    $views = collect(inspectJson(['resource' => 'posts'])['fields'])->firstWhere('attribute', 'views');

    expect($title)->toMatchArray([
        'type' => 'Text',
        'shown_on' => ['index', 'detail', 'create', 'update'],
        'written_on' => ['create', 'update'],
        'sortable' => true,
        'searchable' => true,
    ])
        ->and($title['rules']['create'])->toBe(['required', 'string', 'max:255'])
        ->and($views['written_on'])->toBe([]);
});

it('describes the related resource of relationship fields', function () {
    configureCatalog();

    $category = collect(inspectJson(['resource' => 'products'])['fields'])->firstWhere('attribute', 'category');

    expect($category['relationship'])->toBe('category')
        ->and($category['related_resource'])->toBe('categories');
});

it('finds a resource by class name', function () {
    configureHostApplication();

    expect(inspectJson(['resource' => PostResource::class])['uri_key'])->toBe('posts')
        ->and(inspectJson(['resource' => 'PostResource'])['uri_key'])->toBe('posts');
});

it('describes a resource that admin:doctor rejects, so the clash shows', function () {
    Gate::policy(Post::class, PostPolicy::class);
    Admin::resources([RepeatedFilterResource::class]);

    $resource = inspectJson(['resource' => 'repeated-filter-posts']);

    expect($resource)->not->toHaveKey('error')
        ->and(array_column($resource['filters'], 'key'))->toBe(['is_archived', 'is_archived']);
});

it('shows a summary table and one resource as text', function () {
    configureHostApplication();

    artisan('admin:inspect')
        ->expectsOutputToContain('PostPolicy')
        ->expectsOutputToContain('admin:doctor to find problems')
        ->assertSuccessful();

    artisan('admin:inspect', ['resource' => 'posts'])
        ->expectsOutputToContain('required|string|max:255')
        ->assertSuccessful();
});

it('fails for a resource that is not registered', function () {
    configureHostApplication();

    artisan('admin:inspect', ['resource' => 'missing'])
        ->expectsOutputToContain('No registered resource is called [missing]')
        ->assertFailed();
});
