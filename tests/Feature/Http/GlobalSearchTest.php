<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Search\GlobalSearch;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\SearchableCategoryResource;
use WebtopUs\Admin\Tests\Fixtures\SearchablePostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Category::class, OpenPolicy::class);
    Admin::resources([SearchablePostResource::class, SearchableCategoryResource::class]);
    SearchablePostResource::reset();
    actingAs(User::named('viewer'), 'admin');
});

afterEach(function () {
    SearchablePostResource::reset();
});

function globalSearch(string $term): TestResponse
{
    return getJson(route('admin.api.search', ['q' => $term]));
}

it('groups matches by resource, in registration order, with titles, subtitles and abilities', function () {
    $post = Post::factory()->create(['title' => 'Lamp guide', 'views' => 4]);
    Post::factory()->create(['title' => 'Garden']);
    $category = Category::query()->create(['name' => 'Lamps']);

    globalSearch('lamp')
        ->assertOk()
        ->assertExactJson([
            'data' => [
                [
                    'resource' => 'searchable-posts',
                    'label' => 'Searchable Posts',
                    'icon' => 'layout-grid',
                    'results' => [['id' => $post->getKey(), 'title' => 'Lamp guide', 'subtitle' => '4 views', 'view' => true, 'update' => false]],
                    'has_more' => false,
                ],
                [
                    'resource' => 'searchable-categories',
                    'label' => 'Searchable Categories',
                    'icon' => 'layout-grid',
                    'results' => [['id' => $category->getKey(), 'title' => 'Lamps', 'subtitle' => null, 'view' => true, 'update' => true]],
                    'has_more' => false,
                ],
            ],
            'meta' => ['query' => 'lamp'],
        ]);
});

it('shows the newest matches up to the limit, and says when there are more', function () {
    SearchablePostResource::$usesDefaultSearch = false;
    SearchablePostResource::$search = GlobalSearch::make()->limit(2);

    foreach (['Lamp one', 'Lamp two', 'Lamp three'] as $title) {
        Post::factory()->create(['title' => $title]);
    }

    globalSearch('lamp')
        ->assertJsonPath('data.0.results.*.title', ['Lamp three', 'Lamp two'])
        ->assertJsonPath('data.0.has_more', true);
});

it('leaves out resources with no match, without globalSearch(), or that the admin may not list', function () {
    Post::factory()->create(['title' => 'Lamp guide']);
    Category::query()->create(['name' => 'Lamps']);

    expect(globalSearch('garden')->json('data'))->toBe([]);

    SearchablePostResource::$usesDefaultSearch = false;
    expect(globalSearch('lamp')->json('data.*.resource'))->toBe(['searchable-categories']);

    SearchablePostResource::reset();
    Gate::policy(Category::class, get_class(new class extends OpenPolicy
    {
        public function viewAny(User $user): bool
        {
            return false;
        }
    }));
    expect(globalSearch('lamp')->json('data.*.resource'))->toBe(['searchable-posts']);
});

it('searches through the resource query, so its scoping applies', function () {
    Post::factory()->create(['title' => 'Lamp archived', 'is_archived' => true]);
    Category::query()->create(['name' => 'Lamp hidden', 'is_hidden' => true]);

    expect(globalSearch('lamp')->json('data'))->toBe([]);
});

it('leaves out records the admin may neither view nor edit', function () {
    Category::query()->create(['name' => 'Lamps']);
    Gate::policy(Category::class, get_class(new class extends OpenPolicy
    {
        public function view(): bool
        {
            return false;
        }

        public function update(): bool
        {
            return false;
        }
    }));

    expect(globalSearch('lamp')->json('data'))->toBe([]);
});

it('marks which resources are in the search', function () {
    getJson(route('admin.api.resources.show', 'searchable-posts'))->assertJsonPath('data.global_search', true);
    getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.global_search', false);
});

it('refuses short, missing and long terms, and guests', function () {
    globalSearch('a')->assertUnprocessable()->assertJsonValidationErrors('q');
    getJson(route('admin.api.search'))->assertUnprocessable()->assertJsonValidationErrors('q');
    globalSearch(str_repeat('a', 256))->assertUnprocessable()->assertJsonValidationErrors('q');

    actingAs(User::named('outsider'), 'admin');
    globalSearch('lamp')->assertForbidden();

    auth('admin')->logout();
    globalSearch('lamp')->assertUnauthorized();
});

it('refuses a result limit outside 1 to 20', function (int $limit) {
    GlobalSearch::make()->limit($limit);
})->with([0, 21])->throws(InvalidArgumentException::class);
