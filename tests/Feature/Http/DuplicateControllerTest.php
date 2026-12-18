<?php

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Actions\Duplicate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FileManager;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\Image;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Tests\Fixtures\DuplicatePostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([DuplicatePostResource::class]);
    DuplicatePostResource::reset();
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    DuplicatePostResource::reset();
});

function duplicatedPost(array $attributes = []): Post
{
    return Post::factory()->create(['title' => 'Hello', 'slug' => 'hello', 'body' => 'Text', 'views' => 9, 'draft_token' => 'secret', ...$attributes]);
}

function useDuplicate(?Duplicate $duplicate): void
{
    DuplicatePostResource::$usesDefaultDuplicate = false;
    DuplicatePostResource::$duplicate = $duplicate;
}

describe('definitions', function () {
    it('is off by default', function () {
        $post = duplicatedPost();

        getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.duplicate', null);
        getJson(route('admin.api.records.show', ['posts', $post]))->assertJsonPath('data.abilities.duplicate', false);
        getJson(route('admin.api.records.duplicate.show', ['posts', $post]))->assertNotFound();
        postJson(route('admin.api.records.duplicate.store', ['posts', $post]))->assertNotFound();
    });

    it('describes the form mode, and offers it on records for admins who can create', function () {
        $post = duplicatedPost();

        getJson(route('admin.api.resources.show', 'duplicate-posts'))->assertJsonPath('data.duplicate', ['mode' => 'form', 'confirm' => null]);
        getJson(route('admin.api.records.index', 'duplicate-posts'))->assertJsonPath('data.0.abilities.duplicate', true);
        getJson(route('admin.api.records.show', ['duplicate-posts', $post]))->assertJsonPath('data.abilities.duplicate', true);

        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.resources.show', 'duplicate-posts'))->assertJsonPath('data.duplicate', null);
        getJson(route('admin.api.records.show', ['duplicate-posts', $post]))->assertJsonPath('data.abilities.duplicate', false);
    });

    it('describes the handler mode with its confirmation', function () {
        useDuplicate(Duplicate::make()->handle(fn (Post $post): Post => $post->replicate())->confirm());

        getJson(route('admin.api.resources.show', 'duplicate-posts'))
            ->assertJsonPath('data.duplicate', ['mode' => 'handler', 'confirm' => 'A copy of this record will be created.']);
    });

    it('leaves it out for admins canRun() refuses', function () {
        useDuplicate(Duplicate::make()->canRun(fn (User $user): bool => $user->name === 'someone else'));
        $post = duplicatedPost();

        getJson(route('admin.api.resources.show', 'duplicate-posts'))->assertJsonPath('data.duplicate', null);
        getJson(route('admin.api.records.show', ['duplicate-posts', $post]))->assertJsonPath('data.abilities.duplicate', false);
        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))->assertNotFound();
    });
});

describe('form values', function () {
    it('copies the fields the create form writes, with a free slug, and saves nothing', function () {
        $post = duplicatedPost();

        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $post->getKey(),
                'title' => 'Hello',
                'fields' => ['title' => 'Hello', 'slug' => 'hello-2', 'body' => 'Text'],
                'labels' => [],
            ]]);

        assertDatabaseCount('posts', 1);
    });

    it('counts on from a slug that already ends with a number', function () {
        duplicatedPost();
        duplicatedPost(['slug' => 'hello-2']);
        $copy = duplicatedPost(['slug' => 'hello-3', 'is_archived' => false]);

        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $copy]))->assertJsonPath('data.fields.slug', 'hello-4');
    });

    it('leaves out except() attributes and lets using() change the values', function () {
        useDuplicate(Duplicate::make()->except(['body'])->using(fn (array $values, Post $post): array => [...$values, 'title' => "{$post->title} (copy)"]));
        $post = duplicatedPost();

        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))
            ->assertJsonPath('data.fields', ['title' => 'Hello (copy)', 'slug' => 'hello-2']);
    });

    it('throws when except() names no field', function () {
        Duplicate::make()->except(['missing'])->fieldsFor(new DuplicatePostResource);
    })->throws(LogicException::class, 'leaves [missing] out of duplicates, but no field in fields() has that attribute.');

    it('never copies owned files, passwords, secrets or related lists, but copies library files', function () {
        expect(Image::make('Cover')->isDuplicable())->toBeFalse()
            ->and(Password::make('Password')->isDuplicable())->toBeFalse()
            ->and(Secret::make('Token')->isDuplicable())->toBeFalse()
            ->and(HasMany::make('Comments')->isDuplicable())->toBeFalse()
            ->and(FileManager::make('Hero')->isDuplicable())->toBeTrue()
            ->and(Text::make('Title')->isDuplicable())->toBeTrue();
    });
});

describe('access', function () {
    it('refuses guests and admins who cannot create', function () {
        $post = duplicatedPost();

        actingAs(User::named('viewer'), 'admin');
        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))->assertForbidden();

        auth('admin')->logout();
        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))->assertUnauthorized();
    });

    it('returns 404 for a record outside the query', function () {
        $post = duplicatedPost(['is_archived' => true]);

        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))->assertNotFound();
    });

    it('serves each mode on its own method only', function () {
        $post = duplicatedPost();

        postJson(route('admin.api.records.duplicate.store', ['duplicate-posts', $post]))->assertNotFound();

        useDuplicate(Duplicate::make()->handle(fn (Post $original): Post => tap($original->replicate()->fill(['slug' => 'other']))->save()));

        getJson(route('admin.api.records.duplicate.show', ['duplicate-posts', $post]))->assertNotFound();
    });
});

describe('handler', function () {
    it('runs the handler and answers with the copy', function () {
        useDuplicate(Duplicate::make()->handle(function (Post $original): Post {
            $copy = $original->replicate();
            $copy->forceFill(['slug' => 'hello-copy', 'views' => 0])->save();

            return $copy;
        }));
        $post = duplicatedPost();

        $response = postJson(route('admin.api.records.duplicate.store', ['duplicate-posts', $post]))
            ->assertCreated()
            ->assertJsonPath('data.fields.slug', 'hello-copy')
            ->assertJsonPath('message', 'Created a copy of Hello');

        expect($response->json('data.id'))->not->toBe($post->getKey());
        assertDatabaseCount('posts', 2);
    });

    it('runs a subclass run() method', function () {
        useDuplicate(new class extends Duplicate
        {
            public function usesHandler(): bool
            {
                return true;
            }

            public function run(Model $record): Model
            {
                return tap($record->replicate()->forceFill(['slug' => 'from-subclass']))->save();
            }
        });

        postJson(route('admin.api.records.duplicate.store', ['duplicate-posts', duplicatedPost()]))
            ->assertCreated()
            ->assertJsonPath('data.fields.slug', 'from-subclass');
    });

    it('throws when the handler returns the original or an unsaved record', function (string $returned) {
        useDuplicate(Duplicate::make()->handle(fn (Post $post): Post => $returned === 'original' ? $post : $post->replicate()));

        $this->withoutExceptionHandling();

        postJson(route('admin.api.records.duplicate.store', ['duplicate-posts', duplicatedPost()]));
    })->with(['original', 'unsaved'])->throws(LogicException::class, 'must return a new, saved');

    it('refuses admins who cannot create, before the handler runs', function () {
        $ran = false;
        useDuplicate(Duplicate::make()->handle(function (Post $post) use (&$ran): Post {
            $ran = true;

            return $post;
        }));
        actingAs(User::named('viewer'), 'admin');

        postJson(route('admin.api.records.duplicate.store', ['duplicate-posts', duplicatedPost()]))->assertForbidden();

        expect($ran)->toBeFalse();
    });
});
