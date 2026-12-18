<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\File;
use WebtopUs\Admin\Fields\FileManager;
use WebtopUs\Admin\Fields\HasMany;
use WebtopUs\Admin\Fields\Image;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Repeater;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Tests\Fixtures\Guide;
use WebtopUs\Admin\Tests\Fixtures\GuideResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();

    config()->set('admin.content_locales', ['en' => 'English', 'hy' => 'Armenian']);

    Gate::policy(Guide::class, OpenPolicy::class);
    Admin::resources([GuideResource::class]);

    actingAs(User::named('editor'), 'admin');
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array<string, mixed>
 */
function guidePayload(array $attributes = []): array
{
    return [
        'title' => 'Getting started',
        'faq' => [],
        'steps' => [['name' => 'Install', 'minutes' => 5]],
        'tips' => ['en' => null, 'hy' => null],
        ...$attributes,
    ];
}

it('stores each item through its sub-fields, with an array cast and as JSON text without one', function () {
    $response = postJson(route('admin.api.records.store', 'guides'), guidePayload([
        'faq' => [[
            'question' => 'Is it free?',
            'answer' => '<p>Yes<script>alert(1)</script></p>',
            'featured' => true,
            'published_on' => '2026-03-04',
            'tags' => ['new'],
        ]],
        'steps' => [['name' => 'Install', 'minutes' => 5], ['name' => 'Log in', 'minutes' => null]],
    ]))->assertCreated()
        ->assertJsonPath('data.fields.faq', [[
            'question' => 'Is it free?',
            'answer' => '<p>Yes</p>',
            'featured' => true,
            'published_on' => '2026-03-04',
            'tags' => ['new'],
        ]])
        ->assertJsonPath('data.fields.steps', [['name' => 'Install', 'minutes' => 5], ['name' => 'Log in', 'minutes' => null]]);

    $guide = Guide::query()->findOrFail($response->json('data.id'));

    expect($guide->getAttribute('faq')[0]['answer'])->toBe('<p>Yes</p>')
        ->and(json_decode($guide->getRawOriginal('steps'), true))->toBe([['name' => 'Install', 'minutes' => 5], ['name' => 'Log in', 'minutes' => null]]);
});

it('keeps only declared sub-fields and sanitizes stored items when reading them', function () {
    $guide = Guide::query()->create([
        'title' => 'Guide',
        'faq' => [['question' => 'Why?', 'answer' => '<p onclick="x()">Because</p>', 'secret' => 'hidden'], 'not an item'],
        'steps' => '[{"name":"Install"}]',
    ]);

    getJson(route('admin.api.records.edit', ['guides', $guide]))
        ->assertJsonPath('data.fields.faq', [[
            'question' => 'Why?',
            'answer' => '<p>Because</p>',
            'featured' => false,
            'published_on' => null,
            'tags' => [],
        ]])
        ->assertJsonPath('data.fields.steps', [['name' => 'Install', 'minutes' => null]]);
});

it('returns an empty list when nothing is stored', function () {
    $guide = Guide::query()->create(['title' => 'Guide']);

    getJson(route('admin.api.records.show', ['guides', $guide]))
        ->assertJsonPath('data.fields.faq', [])
        ->assertJsonPath('data.fields.tips', ['en' => null, 'hy' => null]);
});

it('replaces the whole list on update, so items can be reordered and removed', function () {
    $guide = Guide::query()->create([
        'title' => 'Guide',
        'faq' => [['question' => 'First'], ['question' => 'Second'], ['question' => 'Third']],
        'steps' => '[{"name":"Install"}]',
    ]);

    putJson(route('admin.api.records.update', ['guides', $guide]), guidePayload([
        'faq' => [['question' => 'Third'], ['question' => 'First']],
    ]))->assertOk();

    expect(array_column($guide->refresh()->getAttribute('faq'), 'question'))->toBe(['Third', 'First']);

    putJson(route('admin.api.records.update', ['guides', $guide]), guidePayload(['faq' => null]))->assertOk();

    expect($guide->refresh()->getAttribute('faq'))->toBe([]);
});

it('refuses invalid lists, items and sub-field values', function (array $attributes, string $errorKey) {
    postJson(route('admin.api.records.store', 'guides'), guidePayload($attributes))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorKey);
})->with([
    'missing required sub-field' => [['faq' => [['question' => '']]], 'faq.0.question'],
    'sub-field rule' => [['faq' => [['question' => str_repeat('a', 101)]]], 'faq.0.question'],
    'sub-field type rule' => [['steps' => [['name' => 'Install', 'minutes' => -1]]], 'steps.0.minutes'],
    'item list error of a multiple select' => [['faq' => [['question' => 'Why?', 'tags' => ['deleted']]]], 'faq.0.tags.0'],
    'undeclared key in an item' => [['faq' => [['question' => 'Why?', 'secret' => 'x']]], 'faq.0'],
    'item that is not an object' => [['faq' => ['Why?']], 'faq.0'],
    'map instead of a list' => [['faq' => ['first' => ['question' => 'Why?']]], 'faq'],
    'more than the maximum' => [['faq' => array_fill(0, 4, ['question' => 'Why?'])], 'faq'],
    'fewer than the minimum' => [['steps' => []], 'steps'],
    'missing when a minimum is set' => [['steps' => null], 'steps'],
]);

it('names item errors after the repeater, the position and the sub-field', function () {
    $response = postJson(route('admin.api.records.store', 'guides'), guidePayload([
        'faq' => [['question' => 'Why?'], ['question' => '']],
        'tips' => ['en' => null, 'hy' => [['text' => '']]],
    ]))->assertUnprocessable();

    expect($response->json('errors')['faq.1.question'][0])->toContain('FAQ #2 Question')
        ->and($response->json('errors')['tips.hy.0.text'][0])->toContain('Tips (Armenian) #1 Text');
});

it('stores a translatable repeater as one list per content locale', function () {
    $response = postJson(route('admin.api.records.store', 'guides'), guidePayload([
        'tips' => ['en' => [['text' => 'Save often']], 'hy' => []],
    ]))->assertCreated()
        ->assertJsonPath('data.fields.tips', ['en' => [['text' => 'Save often']], 'hy' => null]);

    expect(Guide::query()->findOrFail($response->json('data.id'))->getAttribute('tips'))->toBe(['en' => [['text' => 'Save often']]]);
});

it('refuses other keys in a translatable repeater', function () {
    postJson(route('admin.api.records.store', 'guides'), guidePayload(['tips' => ['fr' => [['text' => 'Bonjour']]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tips');
});

it('describes its sub-fields and limits in the definition', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'guides'))->assertOk()->json('data.fields'))->keyBy('attribute');

    expect($fields['faq']['component'])->toBe('repeater')
        ->and($fields['faq']['sortable'])->toBeFalse()
        ->and($fields['faq']['meta']['item_label'])->toBe('question')
        ->and($fields['faq']['meta']['max_items'])->toBe(3)
        ->and($fields['faq']['meta']['collapsed'])->toBeTrue()
        ->and($fields['steps']['meta']['collapsed'])->toBeFalse()
        ->and(array_column($fields['faq']['meta']['fields'], 'attribute'))->toBe(['question', 'answer', 'featured', 'published_on', 'tags'])
        ->and($fields['faq']['meta']['fields'][0]['required']['create'])->toBeTrue()
        ->and($fields['faq']['required']['create'])->toBeFalse()
        ->and($fields['steps']['required']['create'])->toBeTrue()
        ->and($fields['steps']['meta']['min_items'])->toBe(1);
});

it('refuses sub-fields that cannot be stored inside an item', function (Closure $makeSubField) {
    Repeater::make('Items')->fields([$makeSubField()]);
})->with([
    'belongs to' => [fn (): Field => BelongsTo::make('Category')],
    'belongs to many' => [fn (): Field => BelongsToMany::make('Categories')],
    'has many' => [fn (): Field => HasMany::make('Posts')],
    'file' => [fn (): Field => File::make('Attachment')],
    'image' => [fn (): Field => Image::make('Cover')],
    'file manager' => [fn (): Field => FileManager::make('Hero')],
    'slug' => [fn (): Field => Slug::make('Slug')],
    'password' => [fn (): Field => Password::make('Password')],
    'nested repeater' => [fn (): Field => Repeater::make('Children')->fields([Text::make('Name')])],
    'translatable' => [fn (): Field => Text::make('Name')->translatable()],
    'read-only' => [fn (): Field => Text::make('Name')->readonly()],
    'hidden on a form' => [fn (): Field => Text::make('Name')->hideWhenUpdating()],
])->throws(LogicException::class);

it('refuses a sub-field listed twice', function () {
    Repeater::make('Items')->fields([Text::make('Name'), Text::make('Name')]);
})->throws(LogicException::class, 'listed more than once');

it('refuses a repeater without sub-fields', function () {
    Repeater::make('Items')->toDefinition();
})->throws(LogicException::class, 'needs sub-fields');

it('refuses an item label that is not a sub-field', function () {
    Repeater::make('Items')->fields([Text::make('Name')])->itemLabel('title')->toDefinition();
})->throws(LogicException::class, 'no [title] sub-field');

it('refuses item limits that cannot be met', function (Closure $configure) {
    $configure(Repeater::make('Items'));
})->with([
    'negative minimum' => [fn (Repeater $repeater) => $repeater->minItems(-1)],
    'zero maximum' => [fn (Repeater $repeater) => $repeater->maxItems(0)],
    'maximum below the minimum' => [fn (Repeater $repeater) => $repeater->minItems(3)->maxItems(2)],
    'minimum above the maximum' => [fn (Repeater $repeater) => $repeater->maxItems(2)->minItems(3)],
])->throws(InvalidArgumentException::class);
