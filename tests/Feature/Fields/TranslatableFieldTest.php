<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\Date;
use WebtopUs\Admin\Fields\DateTime;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Support\ContentLocales;
use WebtopUs\Admin\Tests\Fixtures\Article;
use WebtopUs\Admin\Tests\Fixtures\ArticleResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\SpatieArticle;
use WebtopUs\Admin\Tests\Fixtures\SpatieArticleResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();

    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian', 'ru' => 'Russian']);

    Gate::policy(Article::class, OpenPolicy::class);
    Gate::policy(SpatieArticle::class, OpenPolicy::class);
    Admin::resources([ArticleResource::class, SpatieArticleResource::class]);

    actingAs(User::named('editor'), 'admin');
});

function createArticle(array $title, ?array $summary = null): Article
{
    $article = new Article;
    $article->setAttribute('title', $title);
    $article->setAttribute('summary', $summary);
    $article->save();

    return $article;
}

function storedTitle(Article $article): array
{
    return json_decode(DB::table('articles')->where('id', $article->getKey())->value('title'), true);
}

it('stores every language as a JSON map and returns each content locale', function () {
    $response = postJson(route('admin.api.records.store', 'articles'), [
        'title' => ['en' => 'Hello', 'hy' => 'Բարեւ', 'ru' => null],
    ])->assertCreated();

    $response->assertJsonPath('data.fields.title', ['en' => 'Hello', 'hy' => 'Բարեւ', 'ru' => null])
        ->assertJsonPath('data.fields.summary', ['en' => null, 'hy' => null, 'ru' => null]);

    expect(storedTitle(Article::query()->sole()))->toBe(['en' => 'Hello', 'hy' => 'Բարեւ']);
});

it('requires a required field in the main language only', function () {
    postJson(route('admin.api.records.store', 'articles'), ['title' => ['en' => null, 'hy' => 'Բարեւ']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title.en')
        ->assertJsonMissingValidationErrors(['title.hy', 'title.ru']);

    postJson(route('admin.api.records.store', 'articles'), ['title' => ['en' => 'Hello']])->assertCreated();
});

it('applies the field rules to every language', function () {
    postJson(route('admin.api.records.store', 'articles'), [
        'title' => ['en' => 'Hello', 'hy' => str_repeat('ա', 21)],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.hy' => 'Title (Armenian)']);
});

it('rejects a language that is not a content locale', function () {
    postJson(route('admin.api.records.store', 'articles'), ['title' => ['en' => 'Hello', 'fr' => 'Bonjour']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');
});

it('rejects a plain value for a translatable field', function () {
    postJson(route('admin.api.records.store', 'articles'), ['title' => 'Hello'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');
});

it('updates submitted languages, removes cleared ones and keeps unconfigured ones', function () {
    $article = createArticle(['en' => 'Hello', 'hy' => 'Բարեւ', 'de' => 'Hallo']);

    putJson(route('admin.api.records.update', ['articles', $article]), [
        'title' => ['en' => 'Hi', 'hy' => null, 'ru' => 'Привет'],
    ])->assertOk();

    expect(storedTitle($article))->toBe(['en' => 'Hi', 'de' => 'Hallo', 'ru' => 'Привет']);
});

it('shows the interface language and falls back to the main language when it is empty', function () {
    $translated = createArticle(['en' => 'Hello', 'hy' => 'Բարեւ']);
    $untranslated = createArticle(['en' => 'Only English']);

    app()->setLocale('hy');

    getJson(route('admin.api.records.show', ['articles', $translated]))->assertJsonPath('data.title', 'Բարեւ');
    getJson(route('admin.api.records.show', ['articles', $untranslated]))->assertJsonPath('data.title', 'Only English');
});

it('uses the main language when the interface language is not a content locale', function () {
    app()->setLocale('fr');

    expect(ContentLocales::current())->toBe('en')
        ->and(ContentLocales::translate(createArticle(['en' => 'Hello', 'hy' => 'Բարեւ']), 'title'))->toBe('Hello');
});

it('treats a plain value in the column as the main language', function () {
    $article = createArticle(['en' => 'placeholder']);
    DB::table('articles')->where('id', $article->getKey())->update(['title' => '"Legacy"']);

    expect(ContentLocales::stored($article->refresh(), 'title'))->toBe(['en' => 'Legacy']);
});

it('searches every language', function () {
    createArticle(['en' => 'Mountains', 'hy' => 'Լեռներ']);
    createArticle(['en' => 'Rivers', 'hy' => 'Գետեր']);

    getJson(route('admin.api.records.index', ['articles', 'search' => 'Լեռ']))
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.fields.title.en', 'Mountains');
});

it('sorts by the current content language', function () {
    createArticle(['en' => 'Apple', 'hy' => 'Բ']);
    createArticle(['en' => 'Banana', 'hy' => 'Ա']);

    getJson(route('admin.api.records.index', ['articles', 'sort' => 'title']))
        ->assertJsonPath('data.0.fields.title.en', 'Apple');

    app()->setLocale('hy');

    getJson(route('admin.api.records.index', ['articles', 'sort' => 'title']))
        ->assertJsonPath('data.0.fields.title.en', 'Banana');
});

it('marks translatable fields in the resource definition', function () {
    getJson(route('admin.api.resources.show', 'articles'))
        ->assertJsonPath('data.fields.0.translatable', true)
        ->assertJsonPath('data.fields.0.attribute', 'title');
});

it('reads and writes models that use spatie/laravel-translatable', function () {
    $response = postJson(route('admin.api.records.store', 'spatie-articles'), [
        'title' => ['en' => 'Hello', 'hy' => 'Բարեւ'],
    ])->assertCreated();

    $response->assertJsonPath('data.fields.title', ['en' => 'Hello', 'hy' => 'Բարեւ', 'ru' => null]);

    $article = SpatieArticle::query()->sole();

    putJson(route('admin.api.records.update', ['spatie-articles', $article]), [
        'title' => ['en' => 'Hi', 'hy' => null],
    ])->assertOk();

    expect($article->refresh()->getTranslations('title'))->toBe(['en' => 'Hi']);
});

it('falls back to the app locale when no content locales are set', function () {
    config()->set('admin.content_locales', []);
    config()->set('app.locale', 'de');

    expect(ContentLocales::all())->toBe(['de' => 'de'])
        ->and(ContentLocales::main())->toBe('de');
});

it('can make fields that keep their values as they are translatable', function (string $fieldClass) {
    expect($fieldClass::make('Value')->translatable()->isTranslatable())->toBeTrue();
})->with([Text::class, Number::class]);

it('refuses to make fields that transform their values translatable', function (string $fieldClass) {
    $fieldClass::make('Value')->translatable();
})->with([BelongsTo::class, Boolean::class, Select::class, Date::class, DateTime::class])
    ->throws(LogicException::class);
