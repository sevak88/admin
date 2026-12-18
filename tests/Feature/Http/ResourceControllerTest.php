<?php

use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    configureHostApplication();
});

it('lists resources with their abilities', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.index'))
        ->assertOk()
        ->assertJsonPath('data.0.uri_key', 'posts')
        ->assertJsonPath('data.0.label', 'Posts')
        ->assertJsonPath('data.0.abilities', ['view_any' => true, 'create' => false]);
});

it('hides resources the user may not browse', function () {
    Gate::policy(Post::class, DenyingPolicy::class);

    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk()->assertJsonCount(0, 'data');
});

it('describes a resource and its fields', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.show', 'posts'))
        ->assertOk()
        ->assertJsonPath('data.singular_label', 'Post')
        ->assertJsonPath('data.icon', 'layout-grid')
        ->assertJsonPath('data.per_page', 25)
        ->assertJsonPath('data.per_page_options', [10, 25, 50, 100])
        ->assertJsonPath('data.searchable', true)
        ->assertJsonPath('data.fields.0', [
            'attribute' => 'title',
            'label' => 'Title',
            'component' => 'text',
            'sortable' => true,
            'searchable' => true,
            'readonly' => false,
            'translatable' => false,
            'inline_editable' => false,
            'help' => null,
            'default' => null,
            'tab' => null,
            'show_when' => null,
            'depends_on' => [],
            'required' => ['create' => true, 'update' => true],
            'visibility' => ['index' => true, 'detail' => true, 'create' => true, 'update' => true],
            'meta' => [],
        ])
        ->assertJsonPath('data.fields.4.help', 'Used for previews.')
        ->assertJsonPath('data.fields.4.visibility.detail', false)
        ->assertJsonPath('data.tabs', []);
});

it('returns 404 for an unknown resource', function () {
    actingAs(User::named('viewer'), 'admin');

    getJson(route('admin.api.resources.show', 'unknown'))->assertNotFound();
});

class DenyingPolicy
{
    public function viewAny(): bool
    {
        return false;
    }
}
