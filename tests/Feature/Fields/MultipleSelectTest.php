<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Tests\Fixtures\Contact;
use WebtopUs\Admin\Tests\Fixtures\ContactResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Contact::class, OpenPolicy::class);
    Admin::resources([ContactResource::class]);
    actingAs(User::named('editor'), 'admin');
});

it('stores several choices with an array cast and as JSON text without one', function () {
    $response = postJson(route('admin.api.records.store', 'contacts'), [
        'name' => 'Sam',
        'tags' => ['vip', 'news'],
        'topics' => [2, 1],
    ])->assertCreated()
        ->assertJsonPath('data.fields.tags', ['vip', 'news'])
        ->assertJsonPath('data.fields.topics', [2, 1]);

    $contact = Contact::query()->findOrFail($response->json('data.id'));

    expect($contact->getAttribute('tags'))->toBe(['vip', 'news'])
        ->and($contact->getRawOriginal('topics'))->toBe('[2,1]');
});

it('reads stored choices back on the edit form', function () {
    $contact = Contact::query()->create(['name' => 'Sam', 'tags' => ['sale'], 'topics' => '[1]']);

    getJson(route('admin.api.records.edit', ['contacts', $contact]))
        ->assertJsonPath('data.fields.tags', ['sale'])
        ->assertJsonPath('data.fields.topics', [1]);
});

it('returns an empty list when nothing is stored', function () {
    $contact = Contact::query()->create(['name' => 'Sam']);

    getJson(route('admin.api.records.show', ['contacts', $contact]))
        ->assertJsonPath('data.fields.tags', [])
        ->assertJsonPath('data.fields.topics', []);
});

it('clears every choice with an empty list', function () {
    $contact = Contact::query()->create(['name' => 'Sam', 'tags' => ['sale', 'vip'], 'topics' => '[1]']);

    putJson(route('admin.api.records.update', ['contacts', $contact]), ['name' => 'Sam', 'tags' => [], 'topics' => [1]])->assertOk();

    expect($contact->refresh()->getAttribute('tags'))->toBe([]);
});

it('refuses choices that are not options, repeated or a single value', function (array $attributes, string $errorKey) {
    postJson(route('admin.api.records.store', 'contacts'), ['name' => 'Sam', 'topics' => [1], ...$attributes])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorKey);
})->with([
    'unknown option' => [['tags' => ['news', 'deleted']], 'tags.1'],
    'repeated option' => [['tags' => ['news', 'news']], 'tags.0'],
    'single value' => [['tags' => 'news'], 'tags'],
    'more than the host maximum' => [['tags' => ['news', 'sale', 'vip']], 'tags'],
    'empty when required' => [['topics' => []], 'topics'],
]);

it('names item errors after the field', function () {
    $response = postJson(route('admin.api.records.store', 'contacts'), ['name' => 'Sam', 'topics' => [1], 'tags' => ['deleted']]);

    expect($response->json('errors')['tags.0'][0])->toContain('Tags');
});

it('cannot be sorted or searched, because the choices are a JSON list', function () {
    $field = Select::make('Tags')->options(['news' => 'News'])->multiple()->sortable()->searchable();

    expect($field->isSortable())->toBeFalse()->and($field->isSearchable())->toBeFalse();

    getJson(route('admin.api.records.index', ['contacts', 'sort' => 'tags']))->assertUnprocessable();
});

it('tells the frontend it is multiple and starts the create form with no choices', function () {
    $definition = Select::make('Tags')->options(['news' => 'News'])->multiple()->toDefinition();

    expect($definition['meta']['multiple'])->toBeTrue()
        ->and($definition['default'])->toBe([])
        ->and(Select::make('Tags')->options(['news' => 'News'])->toDefinition()['meta']['multiple'])->toBeFalse();
});

it('keeps a host default and drops the empty default when switched back to one choice', function () {
    expect(Select::make('Tags')->default(['news'])->multiple()->toDefinition()['default'])->toBe(['news'])
        ->and(Select::make('Tags')->multiple()->multiple(false)->toDefinition()['default'])->toBeNull();
});

it('checks every choice against the options in the rules', function () {
    $rules = Select::make('Tags')->options(['news' => 'News'])->multiple()->validationRules(FieldContext::Create);

    expect($rules['tags'])->toContain('array')
        ->and($rules['tags.*'])->toContain('distinct');
});
