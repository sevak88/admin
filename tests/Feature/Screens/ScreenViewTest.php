<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Screens\ScreenView;
use WebtopUs\Admin\Tests\Fixtures\Note;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;
use WebtopUs\Admin\Tests\Fixtures\ViewedNoteResource;
use WebtopUs\Admin\Tests\Fixtures\ViewedPostResource;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([ViewedPostResource::class]);
    View::addLocation(dirname(__DIR__, 2).'/Fixtures/views');
});

afterEach(function () {
    ViewedPostResource::$views = [];
    ViewedPostResource::reset();
});

/**
 * @return array<string, string>
 */
function bladeOnEveryScreen(): array
{
    return array_fill_keys(['index', 'create', 'show', 'edit', 'history'], 'posts.screen');
}

describe('paths', function () {
    it('reads a path ending in .vue as a component and any other as Blade', function (string $path, string $name, bool $isVue) {
        $view = ScreenView::from($path);

        expect($view->name)->toBe($name)->and($view->isVue)->toBe($isVue);
    })->with([
        ['orders/Show.vue', 'orders/Show', true],
        ['resources/admin/views/orders/Show.vue', 'orders/Show', true],
        ['admin.orders.show', 'admin.orders.show', false],
        ['shop::orders.show', 'shop::orders.show', false],
        ['resources/views/admin/orders/show.blade.php', 'admin/orders/show', false],
    ]);

    it('refuses a path that names no view', function (string $path) {
        ScreenView::from($path);
    })->with(['', '.vue', 'resources/views/.blade.php'])->throws(InvalidArgumentException::class);

    it('refuses a key that is not a screen', function () {
        ViewedPostResource::$views = ['view' => 'posts.screen'];

        (new ViewedPostResource)->screenViews();
    })->throws(InvalidArgumentException::class, 'Use index, create, show, edit, history.');
});

it('describes each replaced screen, without the name of a Blade view', function () {
    actingAs(User::named('editor'), 'admin');
    ViewedPostResource::$views = ['show' => 'posts/Show.vue', 'create' => 'posts.screen'];

    getJson(route('admin.api.resources.show', 'viewed-posts'))
        ->assertOk()
        ->assertJsonPath('data.views', [
            'show' => ['type' => 'vue', 'name' => 'posts/Show.vue'],
            'create' => ['type' => 'blade', 'name' => null],
        ]);
});

it('sends an empty object for a resource with no views', function () {
    actingAs(User::named('editor'), 'admin');

    expect(getJson(route('admin.api.resources.show', 'posts'))->assertOk()->getContent())->toContain('"views":{}');
});

describe('Blade views', function () {
    beforeEach(function () {
        ViewedPostResource::$views = bladeOnEveryScreen();
    });

    it('renders the list and create screens with the resource and the query', function (string $screen) {
        actingAs(User::named('editor'), 'admin');

        $response = getJson(route('admin.api.resources.view', ['viewed-posts', $screen, 'page' => 3]))
            ->assertOk()
            ->assertJsonPath('data.title', null);

        expect($response->json('data.html'))
            ->toContain("{$screen} of Viewed Posts")
            ->toContain('no record, page 3');
    })->with(['index', 'create']);

    it('renders the screens of a record with the model', function (string $screen) {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create(['title' => 'Tom & Ann']);

        $response = getJson(route('admin.api.records.view', ['viewed-posts', $post, $screen]))->assertOk();

        expect($response->json('data.html'))
            ->toContain("{$screen} of Viewed Posts")
            ->toContain('Tom &amp; Ann')
            ->and($response->json('data.title'))->toBe((new ViewedPostResource)->title($post));
    })->with(['show', 'edit', 'history']);

    it('returns 403 without the ability of the screen', function () {
        actingAs(User::named('viewer'), 'admin');
        $post = Post::factory()->create();

        getJson(route('admin.api.resources.view', ['viewed-posts', 'create']))->assertForbidden();
        getJson(route('admin.api.records.view', ['viewed-posts', $post, 'edit']))->assertForbidden();
        getJson(route('admin.api.records.view', ['viewed-posts', $post, 'show']))->assertOk();
    });

    it('returns 403 for the list without viewAny', function () {
        actingAs(User::named('viewer'), 'admin');
        Gate::policy(Post::class, stdClass::class);

        getJson(route('admin.api.resources.view', ['viewed-posts', 'index']))->assertForbidden();
    });

    it('returns 403 for the history of a resource without an audit log', function () {
        actingAs(User::named('editor'), 'admin');
        ViewedPostResource::$usesDefaultAudit = false;

        getJson(route('admin.api.records.view', ['viewed-posts', Post::factory()->create(), 'history']))->assertForbidden();
    });

    it('refuses guests', function () {
        getJson(route('admin.api.resources.view', ['viewed-posts', 'index']))->assertUnauthorized();
    });

    it('returns 404 for a record outside the resource query', function () {
        actingAs(User::named('editor'), 'admin');

        getJson(route('admin.api.records.view', ['viewed-posts', Post::factory()->create(['is_archived' => true]), 'show']))->assertNotFound();
    });

    it('returns 404 for a screen on the wrong route, an unknown one, and one with no Blade view', function () {
        actingAs(User::named('editor'), 'admin');
        $base = '/admin/api/resources/viewed-posts';

        getJson("{$base}/views/show")->assertNotFound();
        getJson("{$base}/views/nothing")->assertNotFound();

        ViewedPostResource::$views = ['index' => 'posts/Index.vue'];

        getJson("{$base}/views/index")->assertNotFound();
        getJson("{$base}/views/create")->assertNotFound();
    });

    it('shows a soft deleted record but never edits it', function () {
        Gate::policy(Note::class, OpenPolicy::class);
        Admin::resources([ViewedNoteResource::class]);
        actingAs(User::named('editor'), 'admin');
        $note = Note::query()->create(['title' => 'Old note']);
        $note->delete();

        getJson(route('admin.api.records.view', ['viewed-notes', $note, 'show']))->assertOk();
        getJson(route('admin.api.records.view', ['viewed-notes', $note, 'edit']))->assertNotFound();
    });
});
