<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\Gallery;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Price;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\RichText;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Tests\Fixtures\Article;
use WebtopUs\Admin\Tests\Fixtures\Category;
use WebtopUs\Admin\Tests\Fixtures\CategoryResource;
use WebtopUs\Admin\Tests\Fixtures\Document;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\Priority;
use WebtopUs\Admin\Tests\Fixtures\Product;
use WebtopUs\Admin\Tests\Fixtures\ProductStatus;

/**
 * @param  array<string, mixed>  $attributes
 */
function postWith(array $attributes): Post
{
    return (new Post)->forceFill($attributes);
}

it('exports text and numbers as stored, and nothing for an empty value', function () {
    expect(Text::make('Title')->exportValue(postWith(['title' => 'Hello'])))->toBe('Hello')
        ->and(Text::make('Views')->exportValue(postWith(['views' => 7])))->toBe(7)
        ->and(Text::make('Body')->exportValue(postWith(['body' => null])))->toBeNull();
});

it('exports numbers and prices as numbers', function () {
    expect(Number::make('Views')->exportValue(postWith(['views' => '12.50'])))->toBe(12.5)
        ->and(Number::make('Views')->exportValue(postWith(['views' => '3'])))->toBe(3)
        ->and(Number::make('Views')->exportValue(postWith(['views' => null])))->toBeNull()
        ->and(Price::make('Views')->exportValue(postWith(['views' => '19.90'])))->toBe(19.9)
        ->and(Price::make('Views')->minorUnits()->exportValue(postWith(['views' => 1999])))->toBe(19.99)
        ->and(Price::make('Views')->exportValue(postWith(['views' => null])))->toBeNull();
});

it('exports booleans as yes or no in the interface language', function () {
    expect(Boolean::make('Archived', 'is_archived')->exportValue(postWith(['is_archived' => 1])))->toBe('Yes')
        ->and(Boolean::make('Archived', 'is_archived')->exportValue(postWith(['is_archived' => 0])))->toBe('No');
});

it('exports option text for one or several choices, including enum casts', function () {
    $product = (new Product)->forceFill(['status' => 'live']);

    expect(Select::make('Status')->enum(ProductStatus::class)->exportValue($product))->toBe('Live')
        ->and(Select::make('Title')->options(['a' => 'Apple', 'b' => 'Banana'])->multiple()->exportValue(postWith(['title' => '["b","a","gone"]'])))->toBe('Banana, Apple, gone')
        ->and(Select::make('Title')->options(['a' => 'Apple'])->exportValue(postWith(['title' => null])))->toBeNull()
        ->and(Select::make('Views')->options([1 => 'Low', 2 => 'High'])->exportValue(postWith(['views' => 2])))->toBe('High');
});

it('exports rich text as plain text with a line per block', function () {
    $html = '<h2>Title</h2><p>One &amp; <strong>two</strong><br>three</p><ul><li>First</li><li>Second</li></ul><script>alert(1)</script>';

    expect(RichText::make('Body')->exportValue(postWith(['body' => $html])))->toBe("Title\nOne & two\nthree\nFirst\nSecond")
        ->and(RichText::make('Body')->exportValue(postWith(['body' => '<p> </p>'])))->toBeNull();
});

it('exports a translatable value in the list language, falling back to the main language', function () {
    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);
    $article = (new Article)->forceFill(['title' => ['en' => 'Hello', 'hy' => 'Բարեւ'], 'summary' => ['en' => 'Only English']]);

    app()->setLocale('hy');

    expect(Text::make('Title')->translatable()->exportValue($article))->toBe('Բարեւ')
        ->and(Text::make('Summary')->translatable()->exportValue($article))->toBe('Only English');

    app()->setLocale('en');

    expect(Text::make('Title')->translatable()->exportValue($article))->toBe('Hello');
});

it('exports dates in the field format', function () {
    $product = (new Product)->forceFill(['released_on' => '2026-03-04']);

    expect(Date::make('Released On')->exportValue($product))->toBe('2026-03-04');
});

it('exports gallery paths, repeater items as JSON and whether a secret is set', function () {
    $document = (new Document)->forceFill(['photos' => [['path' => 'photos/a.jpg', 'alt' => 'A'], ['path' => 'photos/b.jpg', 'alt' => null]]]);
    $repeater = Repeater::make('Steps', 'body')->fields([Text::make('Name'), Number::make('Minutes')]);

    expect(Gallery::make('Photos')->exportValue($document))->toBe('photos/a.jpg, photos/b.jpg')
        ->and(Gallery::make('Photos')->exportValue(new Document))->toBeNull()
        ->and($repeater->exportValue(postWith(['body' => '[{"name":"Mix","minutes":5}]'])))->toBe('[{"name":"Mix","minutes":5}]')
        ->and(Secret::make('Draft Token')->exportValue(postWith(['draft_token' => 'abc'])))->toBe('Set')
        ->and(Secret::make('Draft Token')->exportValue(postWith(['draft_token' => null])))->toBe('Not set');
});

it('exports related titles joined by commas', function () {
    configureHostApplication();
    Gate::policy(Category::class, OpenPolicy::class);
    $product = Product::query()->create(['name' => 'Lamp', 'in_stock' => true]);
    $product->categories()->attach([
        Category::query()->create(['name' => 'Lighting'])->getKey(),
        Category::query()->create(['name' => 'Home'])->getKey(),
    ]);

    expect(BelongsToMany::make('Categories')->resource(CategoryResource::class)->exportValue($product->refresh()))->toBe('Lighting, Home');
});

it('never exports a password', function () {
    expect(Password::make('Password')->isExportable())->toBeFalse()
        ->and(Text::make('Title')->isExportable())->toBeTrue();
});

it('exports enums the field passes through as their value', function () {
    expect(Text::make('Title')->exportValue(postWith(['title' => Priority::cases()[0]])))->toBe(Priority::cases()[0]->value);
});
