<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\AdminPostPolicy;
use WebtopUs\Admin\Tests\Fixtures\NoteResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    config()->set('admin.roles.enabled', true);
    Admin::resources([PostResource::class]);
});

afterEach(function () {
    NoteResource::reset();
});

it('refuses every resource to an admin without a role', function () {
    actingAs(createAdminUser(), 'admin');
    Post::factory()->create();

    getJson(route('admin.api.records.index', 'posts'))->assertForbidden();
    expect(getJson(route('admin.api.resources.index'))->assertOk()->json('data.*.uri_key'))->not->toContain('posts');
});

it('allows what the role grants on a model without a policy, and nothing more', function () {
    $admin = createAdminUser();
    giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');
    $post = Post::factory()->create(['title' => 'First']);

    getJson(route('admin.api.records.index', 'posts'))
        ->assertOk()
        ->assertJsonPath('data.0.abilities.view', true)
        ->assertJsonPath('data.0.abilities.update', false)
        ->assertJsonPath('data.0.abilities.delete', false);

    getJson(route('admin.api.records.show', ['posts', $post]))->assertOk();
    putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])->assertForbidden();
    deleteJson(route('admin.api.records.destroy', ['posts', $post]))->assertForbidden();
    postJson(route('admin.api.records.store', 'posts'), ['title' => 'New', 'slug' => 'new'])->assertForbidden();
});

it('lets a role write when it grants the abilities', function () {
    $admin = createAdminUser();
    giveRole($admin, ['posts.view', 'posts.create', 'posts.update']);
    actingAs($admin, 'admin');
    $post = Post::factory()->create();

    postJson(route('admin.api.records.store', 'posts'), ['title' => 'New', 'slug' => 'new'])->assertCreated();
    putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])->assertOk();
});

it('combines the permissions of every role', function () {
    $admin = createAdminUser();
    giveRole($admin, ['posts.view']);
    giveRole($admin, ['posts.update']);
    actingAs($admin, 'admin');
    $post = Post::factory()->create();

    putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Changed', 'slug' => 'changed'])->assertOk();
});

it('still applies the model policy after the role allows', function () {
    Gate::policy(Post::class, AdminPostPolicy::class);
    $admin = createAdminUser();
    giveRole($admin, ['posts.view', 'posts.update']);
    actingAs($admin, 'admin');
    $locked = Post::factory()->create(['title' => 'Locked']);
    $open = Post::factory()->create(['title' => 'Open']);

    putJson(route('admin.api.records.update', ['posts', $locked]), ['title' => 'Locked', 'slug' => 'locked'])->assertForbidden();
    putJson(route('admin.api.records.update', ['posts', $open]), ['title' => 'Open', 'slug' => 'open'])->assertOk();
});

it('lets the role refuse what the policy would allow', function () {
    Gate::policy(Post::class, AdminPostPolicy::class);
    $admin = createAdminUser();
    giveRole($admin, ['posts.view']);
    actingAs($admin, 'admin');
    $post = Post::factory()->create(['title' => 'Open']);

    putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Open', 'slug' => 'open'])->assertForbidden();
});

it('allows everything to a super admin', function () {
    $admin = createAdminUser();
    giveRole($admin, isSuper: true);
    actingAs($admin, 'admin');
    $post = Post::factory()->create();

    getJson(route('admin.api.records.index', 'posts'))->assertOk()->assertJsonPath('data.0.abilities.delete', true);
    deleteJson(route('admin.api.records.destroy', ['posts', $post]))->assertNoContent();
});

it('refuses a user model without roles while they are on', function () {
    Gate::define('viewAdmin', fn (User $user): bool => true);
    actingAs(User::named('editor'), 'admin');

    getJson(route('admin.api.records.index', 'posts'))->assertForbidden();
});

it('leaves access to policies while roles are off', function () {
    config()->set('admin.roles.enabled', false);
    Gate::policy(Post::class, AdminPostPolicy::class);
    actingAs(createAdminUser(), 'admin');
    $post = Post::factory()->create(['title' => 'Open']);

    putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'Open', 'slug' => 'open'])->assertOk();
    expect(getJson(route('admin.api.resources.index'))->json('data.*.uri_key'))->not->toContain('admin-roles');
});

it('needs files.manage for the file library while roles are on', function () {
    $admin = createAdminUser();
    $other = createAdminUser('other@example.test');
    giveRole($admin, ['files.manage']);

    expect(Gate::forUser($admin)->allows('manageAdminFiles'))->toBeTrue()
        ->and(Gate::forUser($other)->allows('manageAdminFiles'))->toBeFalse();

    config()->set('admin.roles.enabled', false);

    expect(Gate::forUser($other)->allows('manageAdminFiles'))->toBeTrue();
});

it('offers restore and permanent delete only with soft deletes, and leaves out denied abilities', function () {
    NoteResource::$denied = [RecordAction::Create];
    Admin::resources([NoteResource::class]);
    $admin = createAdminUser();
    giveRole($admin, isSuper: true);
    actingAs($admin, 'admin');

    $permissions = collect(Roles::catalogue())->keyBy('key');

    expect(array_column($permissions['posts']['permissions'], 'ability'))->toBe(['view', 'create', 'update', 'delete'])
        ->and(array_column($permissions['notes']['permissions'], 'ability'))->toBe(['view', 'update', 'delete', 'restore', 'forceDelete'])
        ->and(array_column($permissions['global']['permissions'], 'key'))->toBe(['files.manage'])
        ->and($permissions->keys()->all())->toContain('admin-roles', 'admin-users');
});
