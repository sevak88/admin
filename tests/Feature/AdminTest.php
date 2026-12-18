<?php

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\Discovery\WidgetResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\PostResource;

function configureDiscovery(): void
{
    config()->set('admin.resources.path', __DIR__.'/../Fixtures/Discovery');
    config()->set('admin.resources.namespace', 'WebtopUs\\Admin\\Tests\\Fixtures\\Discovery');
}

it('finds a registered resource by its URI key', function () {
    $admin = app(Admin::class)->resources([PostResource::class]);

    expect($admin->findResource('posts'))->toBeInstanceOf(PostResource::class)
        ->and($admin->findResource('unknown'))->toBeNull();
});

it('rejects two resources sharing a URI key', function () {
    $conflictingResource = new class extends Resource
    {
        public static function uriKey(): string
        {
            return 'posts';
        }

        public static function model(): string
        {
            return Post::class;
        }

        public function fields(): array
        {
            return [];
        }
    };

    app(Admin::class)->resources([PostResource::class, $conflictingResource::class]);
})->throws(InvalidArgumentException::class, 'The URI key [posts] is already used');

it('finds resources in the configured directory', function () {
    configureDiscovery();

    expect(app(Admin::class)->findResource('widgets'))->toBeInstanceOf(WidgetResource::class);
});

it('skips abstract classes and classes that are not resources', function () {
    configureDiscovery();

    $classes = array_map(get_class(...), app(Admin::class)->registeredResources());

    expect($classes)->toBe([WidgetResource::class]);
});

it('keeps resources registered by hand next to discovered ones', function () {
    configureDiscovery();

    $admin = app(Admin::class)->resources([PostResource::class]);

    expect($admin->findResource('posts'))->toBeInstanceOf(PostResource::class)
        ->and($admin->findResource('widgets'))->toBeInstanceOf(WidgetResource::class);
});

it('allows a discovered resource to also be registered by hand', function () {
    configureDiscovery();

    $admin = app(Admin::class)->resources([WidgetResource::class]);

    expect($admin->registeredResources())->toHaveCount(1);
});

it('does not discover when the path is null', function () {
    configureDiscovery();
    config()->set('admin.resources.path', null);

    expect(app(Admin::class)->findResource('widgets'))->toBeNull();
});

it('ignores a directory that does not exist', function () {
    config()->set('admin.resources.path', '/missing/directory');

    expect(app(Admin::class)->registeredResources())->toBe([]);
});

it('derives names from the resource class', function (string $class, string $uriKey, string $label, string $singularLabel) {
    expect($class::uriKey())->toBe($uriKey)
        ->and((new $class)->label())->toBe($label)
        ->and((new $class)->singularLabel())->toBe($singularLabel);
})->with([
    'one word' => [PostResource::class, 'posts', 'Posts', 'Post'],
    'two words' => [BlogPostResource::class, 'blog-posts', 'Blog Posts', 'Blog Post'],
]);

class BlogPostResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public function fields(): array
    {
        return [];
    }

    public function title(Model $record): string
    {
        return '';
    }
}
