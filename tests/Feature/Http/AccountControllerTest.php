<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use WebtopUs\Admin\Http\Middleware\SetAdminLocale;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Notifications\VerifyAdminEmail;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\withSession;

it('returns 401 for guests', function () {
    getJson(route('admin.api.account.show'))->assertUnauthorized();
});

it('shows the account of the logged-in admin', function () {
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.account.show'))
        ->assertOk()
        ->assertExactJson(['data' => [
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'email_verification' => true,
            'can_delete' => false,
            'two_factor' => ['available' => false, 'method' => null, 'enabled' => false, 'enabled_method' => null, 'recovery_codes_left' => 0],
        ]]);
});

it('returns 404 for every account route while the account page is off', function () {
    config()->set('admin.account.enabled', false);
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.account.show'))->assertNotFound();
    putJson(route('admin.api.account.update'), ['name' => 'Sam', 'email' => 'admin@example.test'])->assertNotFound();
    putJson(route('admin.api.account.password'), [])->assertNotFound();
    postJson(route('admin.api.account.other-browsers.logout'), [])->assertNotFound();
    deleteJson(route('admin.api.account.destroy'), [])->assertNotFound();
});

it('passes the frontend whether the account page is on', function () {
    actingAs(createAdminUser(), 'admin');

    $this->get(route('admin.app'))->assertViewHas('config.accountEnabled', true);

    config()->set('admin.account.enabled', false);

    $this->get(route('admin.app'))->assertViewHas('config.accountEnabled', false);
});

it('changes the name without the current password', function () {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.update'), ['name' => 'Sam Admin', 'email' => 'admin@example.test'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Sam Admin')
        ->assertJsonPath('redirect', null);

    expect($adminUser->refresh()->name)->toBe('Sam Admin');
});

it('requires the current password to change the email', function (?string $currentPassword) {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.update'), ['name' => 'Admin', 'email' => 'new@example.test', 'current_password' => $currentPassword])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect($adminUser->refresh()->email)->toBe('admin@example.test');
})->with([null, 'wrong-password']);

it('refuses an email another account uses', function () {
    createAdminUser('taken@example.test');
    actingAs(createAdminUser(), 'admin');

    putJson(route('admin.api.account.update'), ['name' => 'Admin', 'email' => 'taken@example.test', 'current_password' => 'correct-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('asks to verify a changed email while verification is on', function () {
    Notification::fake();
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.update'), ['name' => 'Admin', 'email' => 'new@example.test', 'current_password' => 'correct-password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('admin.verification.notice'));

    expect($adminUser->refresh())
        ->email->toBe('new@example.test')
        ->hasVerifiedEmail()->toBeFalse();

    Notification::assertSentTo($adminUser, VerifyAdminEmail::class);
});

it('keeps a changed email verified while verification is off', function () {
    Notification::fake();
    config()->set('admin.registration.email_verification', false);
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.update'), ['name' => 'Admin', 'email' => 'new@example.test', 'current_password' => 'correct-password'])
        ->assertOk()
        ->assertJsonPath('redirect', null);

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
});

it('changes the password with the current one and keeps this login', function () {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.password'), [
        'current_password' => 'correct-password',
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertOk();

    expect(Hash::check('a-new-password', $adminUser->refresh()->password))->toBeTrue();

    getJson(route('admin.api.account.show'))->assertOk();
});

it('refuses a password change with a wrong current password or no confirmation', function (array $values, string $invalidField) {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    putJson(route('admin.api.account.password'), $values)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($invalidField);

    expect(Hash::check('correct-password', $adminUser->refresh()->password))->toBeTrue();
})->with([
    'wrong current password' => [['current_password' => 'wrong', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'], 'current_password'],
    'unconfirmed' => [['current_password' => 'correct-password', 'password' => 'a-new-password', 'password_confirmation' => 'different'], 'password'],
]);

it('logs out other browsers with the current password and keeps the password', function () {
    $adminUser = createAdminUser();
    $previousHash = $adminUser->password;
    actingAs($adminUser, 'admin');

    postJson(route('admin.api.account.other-browsers.logout'), ['current_password' => 'correct-password'])->assertOk();

    expect($adminUser->refresh()->password)->not->toBe($previousHash)
        ->and(Hash::check('correct-password', $adminUser->password))->toBeTrue();

    getJson(route('admin.api.account.show'))->assertOk();
});

it('refuses to log out other browsers with a wrong password', function () {
    $adminUser = createAdminUser();
    $previousHash = $adminUser->password;
    actingAs($adminUser, 'admin');

    postJson(route('admin.api.account.other-browsers.logout'), ['current_password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect($adminUser->refresh()->password)->toBe($previousHash);
});

it('deletes the account and logs out of the admin only', function () {
    createAdminUser('other@example.test');
    $adminUser = createAdminUser();
    $hostUser = User::named('editor');
    Auth::guard('web')->login($hostUser);
    actingAs($adminUser, 'admin');

    deleteJson(route('admin.api.account.destroy'), ['current_password' => 'correct-password'])
        ->assertOk()
        ->assertJsonPath('redirect', route('admin.login'));

    expect(AdminUser::query()->whereKey($adminUser->getKey())->exists())->toBeFalse();
    assertGuest('admin');
    expect(Auth::guard('web')->user()?->is($hostUser))->toBeTrue();
});

it('refuses to delete the only account', function () {
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    deleteJson(route('admin.api.account.destroy'), ['current_password' => 'correct-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password' => 'only account']);

    expect($adminUser->exists())->toBeTrue();
});

it('refuses to delete the account with a wrong password', function () {
    createAdminUser('other@example.test');
    $adminUser = createAdminUser();
    actingAs($adminUser, 'admin');

    deleteJson(route('admin.api.account.destroy'), ['current_password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect(AdminUser::query()->whereKey($adminUser->getKey())->exists())->toBeTrue();
});

it('offers and allows deletion only while it is on and another account exists', function () {
    createAdminUser('other@example.test');
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.account.show'))->assertJsonPath('data.can_delete', true);

    config()->set('admin.account.deletion', false);

    getJson(route('admin.api.account.show'))->assertJsonPath('data.can_delete', false);
    deleteJson(route('admin.api.account.destroy'), ['current_password' => 'correct-password'])->assertNotFound();
});

it('names fields in validation messages in the admin language', function () {
    config()->set('admin.locales', ['en' => 'English', 'ru' => 'Русский']);
    Lang::addLines(['ui.account_current_password' => 'Текущий пароль'], 'ru', 'admin');
    actingAs(createAdminUser(), 'admin');

    withSession([SetAdminLocale::SESSION_KEY => 'ru'])
        ->putJson(route('admin.api.account.password'), ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.current_password.0', fn (string $message): bool => str_contains($message, 'Текущий пароль'));
});
