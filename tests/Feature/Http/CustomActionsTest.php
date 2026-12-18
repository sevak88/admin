<?php

use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\ActionResult;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\ActionPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([ActionPostResource::class]);
    ActionPostResource::$ran = [];
    ActionPostResource::$actions = null;
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    ActionPostResource::$ran = [];
    ActionPostResource::$actions = null;
});

function runRecordAction(Post $post, string $action): TestResponse
{
    return postJson(route('admin.api.records.actions.run', ['action-posts', $post, $action]));
}

it('lists the record actions offered for each record', function () {
    $post = Post::factory()->create(['views' => 3]);

    $actions = collect(getJson(route('admin.api.records.index', 'action-posts'))->assertOk()->json('data.0.actions'));

    expect($actions->pluck('key')->all())->toBe(['reset-views', 'ping', 'fail', 'secret', 'wipe', 'preview'])
        ->and($actions->firstWhere('key', 'reset-views'))->toBe([
            'key' => 'reset-views',
            'label' => 'Reset views',
            'icon' => 'refresh-cw',
            'confirm' => null,
            'destructive' => false,
            'url' => null,
            'new_tab' => false,
            'form' => false,
        ])
        ->and($actions->firstWhere('key', 'wipe'))->toMatchArray(['destructive' => true, 'confirm' => 'Run Wipe now?'])
        ->and($actions->firstWhere('key', 'preview'))->toMatchArray(['url' => "/posts/{$post->getKey()}", 'new_tab' => true]);
});

it('sends record actions on the detail page but not the edit form', function () {
    $post = Post::factory()->create(['views' => 3]);

    expect(getJson(route('admin.api.records.show', ['action-posts', $post]))->json('data.actions'))->toHaveCount(6)
        ->and(getJson(route('admin.api.records.edit', ['action-posts', $post]))->json('data.actions'))->toBe([]);
});

it('leaves out actions hidden for a record', function () {
    Post::factory()->create(['views' => 0]);

    $keys = collect(getJson(route('admin.api.records.index', 'action-posts'))->json('data.0.actions'))->pluck('key');

    expect($keys)->not->toContain('reset-views')->toContain('ping');
});

it('lists standalone actions in the resource definition', function () {
    $actions = getJson(route('admin.api.resources.show', 'action-posts'))->assertOk()->json('data.actions');

    expect(collect($actions)->pluck('key')->all())->toBe(['export', 'open-site']);
});

it('runs a record action and returns its message', function () {
    $post = Post::factory()->create(['title' => 'Hello', 'views' => 3]);

    runRecordAction($post, 'reset-views')
        ->assertOk()
        ->assertExactJson(['data' => ['type' => 'message', 'message' => 'Reset views of Hello', 'url' => null]]);

    assertDatabaseHas('posts', ['id' => $post->getKey(), 'views' => 0]);
    expect(ActionPostResource::$ran)->toBe(["reset-views:{$post->getKey()}"]);
});

it('returns a default message when the action returns nothing', function () {
    $post = Post::factory()->create();

    runRecordAction($post, 'ping')->assertOk()->assertJsonPath('data', ['type' => 'message', 'message' => 'Ping done', 'url' => null]);
});

it('returns an error result', function () {
    runRecordAction(Post::factory()->create(), 'fail')->assertOk()->assertJsonPath('data.type', 'error')->assertJsonPath('data.message', 'It did not work');
});

it('runs a standalone action that downloads a file', function () {
    $response = post(route('admin.api.actions.run', ['action-posts', 'export']))->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('posts.csv')
        ->and($response->streamedContent())->toBe("id,title\n");
});

it('runs a standalone action that opens a url', function () {
    postJson(route('admin.api.actions.run', ['action-posts', 'open-site']))
        ->assertOk()
        ->assertJsonPath('data', ['type' => 'open', 'message' => null, 'url' => 'https://example.test']);
});

it('returns 404 for an unknown action', function () {
    runRecordAction(Post::factory()->create(), 'missing')->assertNotFound();
    postJson(route('admin.api.actions.run', ['action-posts', 'missing']))->assertNotFound();
});

it('returns 404 for an action of the other kind', function () {
    runRecordAction(Post::factory()->create(), 'export')->assertNotFound();
    postJson(route('admin.api.actions.run', ['action-posts', 'reset-views']))->assertNotFound();
});

it('returns 404 for a link action, which never runs on the server', function () {
    runRecordAction(Post::factory()->create(), 'preview')->assertNotFound();
});

it('refuses a record the action is hidden for', function () {
    $post = Post::factory()->create(['views' => 0]);

    runRecordAction($post, 'reset-views')->assertForbidden();
    expect(ActionPostResource::$ran)->toBe([]);
});

it('returns 404 for a record outside the resource query', function () {
    $post = Post::factory()->create(['is_archived' => true]);

    runRecordAction($post, 'ping')->assertNotFound();
    expect(ActionPostResource::$ran)->toBe([]);
});

it('refuses an action without the ability it needs', function () {
    actingAs(User::named('viewer'), 'admin');
    $post = Post::factory()->create(['views' => 3]);

    runRecordAction($post, 'reset-views')->assertForbidden();
    runRecordAction($post, 'ping')->assertOk();

    $keys = collect(getJson(route('admin.api.records.index', 'action-posts'))->json('data.0.actions'))->pluck('key');
    expect($keys)->not->toContain('reset-views')->not->toContain('wipe')->toContain('ping');
});

it('hides and refuses an action the admin may not run', function () {
    actingAs(User::named('viewer'), 'admin');
    $post = Post::factory()->create();

    runRecordAction($post, 'secret')->assertNotFound();
    expect(collect(getJson(route('admin.api.records.show', ['action-posts', $post]))->json('data.actions'))->pluck('key'))->not->toContain('secret');
});

it('refuses guests and admins who fail the gate', function () {
    $post = Post::factory()->create();

    auth('admin')->logout();
    runRecordAction($post, 'ping')->assertUnauthorized();

    actingAs(User::named('outsider'), 'admin');
    runRecordAction($post, 'ping')->assertForbidden();

    expect(ActionPostResource::$ran)->toBe([]);
});

it('refuses two actions with the same key', function () {
    $this->withoutExceptionHandling();
    ActionPostResource::$actions = [Action::make('Go'), Action::make('Go')];

    getJson(route('admin.api.resources.show', 'action-posts'));
})->throws(LogicException::class, 'has two actions with the key [go]');

it('refuses an invalid key', function () {
    Action::make('Go', 'Not valid');
})->throws(InvalidArgumentException::class, 'is not a valid action key');

it('refuses unsafe link urls', function (string $url) {
    Action::link('Bad', fn (): string => $url)->url(null);
})->with(['javascript:alert(1)', '//evil.test', 'ftp://example.test'])->throws(InvalidArgumentException::class);

it('refuses unsafe result urls', function () {
    ActionResult::redirect('javascript:alert(1)');
})->throws(InvalidArgumentException::class);

it('fails when a handler returns something it cannot show', function () {
    $this->withoutExceptionHandling();
    ActionPostResource::$actions = [Action::make('Odd')->handle(fn (): int => 1)];

    runRecordAction(Post::factory()->create(), 'odd');
})->throws(LogicException::class, 'returned int');

it('fails when an action has no handler', function () {
    $this->withoutExceptionHandling();
    ActionPostResource::$actions = [Action::make('Empty')];

    runRecordAction(Post::factory()->create(), 'empty');
})->throws(LogicException::class, 'needs ->handle()');
