<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Tests\Fixtures\AdminUserResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(AdminUser::class, OpenPolicy::class);
    Admin::resources([AdminUserResource::class]);
    actingAs(User::named('editor'), 'admin');
});

function storeAdminUser(array $attributes = []): AdminUser
{
    $response = postJson(route('admin.api.records.store', 'admin-users'), [
        'name' => 'Sam',
        'email' => 'sam@example.test',
        'password' => 'first-password',
        ...$attributes,
    ])->assertCreated();

    return AdminUser::query()->findOrFail($response->json('data.id'));
}

it('stores the password as a hash that matches it', function () {
    $adminUser = storeAdminUser();

    expect($adminUser->getAttribute('password'))->not->toBe('first-password')
        ->and(Hash::check('first-password', $adminUser->getAttribute('password')))->toBeTrue();
});

it('never sends the stored hash to the browser', function () {
    $adminUser = storeAdminUser();

    $edit = getJson(route('admin.api.records.edit', ['admin-users', $adminUser]))->assertOk();

    expect($edit->json('data.fields'))->toHaveKey('password')
        ->and($edit->json('data.fields.password'))->toBeNull()
        ->and($edit->getContent())->not->toContain($adminUser->getAttribute('password'));
});

it('keeps the current password when the input is left empty on update', function () {
    $adminUser = storeAdminUser();
    $storedHash = $adminUser->getAttribute('password');

    putJson(route('admin.api.records.update', ['admin-users', $adminUser]), [
        'name' => 'Sam Renamed',
        'email' => 'sam@example.test',
        'password' => null,
    ])->assertOk();

    expect($adminUser->refresh()->getAttribute('password'))->toBe($storedHash)
        ->and($adminUser->getAttribute('name'))->toBe('Sam Renamed');
});

it('replaces the password when a new one is submitted on update', function () {
    $adminUser = storeAdminUser();

    putJson(route('admin.api.records.update', ['admin-users', $adminUser]), [
        'name' => 'Sam',
        'email' => 'sam@example.test',
        'password' => 'second-password',
    ])->assertOk();

    expect(Hash::check('second-password', $adminUser->refresh()->getAttribute('password')))->toBeTrue();
});

it('applies the host rules to a submitted password', function (array $attributes) {
    postJson(route('admin.api.records.store', 'admin-users'), [
        'name' => 'Sam',
        'email' => 'sam@example.test',
        ...$attributes,
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
})->with([
    'missing on create' => [[]],
    'too short' => [['password' => 'short']],
    'not text' => [['password' => ['first-password']]],
]);

it('hides the field from the list and the detail page', function () {
    $field = Password::make('Password');

    expect($field->isVisibleOn(FieldContext::Index))->toBeFalse()
        ->and($field->isVisibleOn(FieldContext::Detail))->toBeFalse()
        ->and($field->isVisibleOn(FieldContext::Create))->toBeTrue()
        ->and($field->isVisibleOn(FieldContext::Update))->toBeTrue();
});

it('can never be sorted, searched or translated', function () {
    $field = Password::make('Password')->sortable()->searchable();

    expect($field->isSortable())->toBeFalse()
        ->and($field->isSearchable())->toBeFalse()
        ->and(fn () => $field->translatable())->toThrow(LogicException::class);
});

it('sends the generator length only when the generator is on', function () {
    expect(Password::make('Password')->toDefinition()['meta'])->toBe(['generator' => null])
        ->and(Password::make('Password')->withGenerator()->toDefinition()['meta'])->toBe(['generator' => ['length' => 20]]);

    getJson(route('admin.api.resources.show', 'admin-users'))
        ->assertOk()
        ->assertJsonPath('data.fields.2.component', 'password')
        ->assertJsonPath('data.fields.2.meta.generator.length', 24);
});

it('refuses generator lengths outside the allowed range', function (int $length) {
    Password::make('Password')->withGenerator($length);
})->throws(InvalidArgumentException::class)->with([7, 129]);
