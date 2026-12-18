<?php

use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Email;
use WebtopUs\Admin\Fields\Url;
use WebtopUs\Admin\Tests\Fixtures\Contact;
use WebtopUs\Admin\Tests\Fixtures\ContactResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Contact::class, OpenPolicy::class);
    Admin::resources([ContactResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function contactAttributes(array $attributes = []): array
{
    return ['name' => 'Sam', 'topics' => [1], ...$attributes];
}

it('saves an email address and a web address', function () {
    postJson(route('admin.api.records.store', 'contacts'), contactAttributes([
        'email' => 'sam@example.test',
        'website' => 'https://example.test/about',
    ]))->assertCreated()
        ->assertJsonPath('data.fields.email', 'sam@example.test')
        ->assertJsonPath('data.fields.website', 'https://example.test/about');

    assertDatabaseHas('contacts', ['email' => 'sam@example.test', 'website' => 'https://example.test/about']);
});

it('leaves both optional when the host sets no rules', function () {
    postJson(route('admin.api.records.store', 'contacts'), contactAttributes(['email' => null, 'website' => null]))->assertCreated();
});

it('rejects values that are not an email address or a web address', function (string $attribute, mixed $value) {
    postJson(route('admin.api.records.store', 'contacts'), contactAttributes([$attribute => $value]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($attribute);
})->with([
    'email without domain' => ['email', 'sam'],
    'email as a list' => ['email', ['sam@example.test']],
    'url without scheme' => ['website', 'example.test'],
    'javascript url' => ['website', 'javascript:alert(1)'],
    'ftp url' => ['website', 'ftp://example.test/file'],
    'data url' => ['website', 'data:text/html,<script>alert(1)</script>'],
]);

it('uses their own frontend components', function () {
    getJson(route('admin.api.resources.show', 'contacts'))
        ->assertJsonPath('data.fields.1.component', 'email')
        ->assertJsonPath('data.fields.2.component', 'url');
});

it('allows a translatable web address but not a translatable email address', function () {
    expect(Url::make('Website')->translatable()->isTranslatable())->toBeTrue()
        ->and(fn () => Email::make('Email')->translatable())->toThrow(LogicException::class);
});
