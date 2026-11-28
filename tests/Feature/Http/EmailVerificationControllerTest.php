<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Sevak88\Admin\Models\AdminUser;
use Sevak88\Admin\Notifications\VerifyAdminEmail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

function createUnverifiedAdminUser(): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'Sam',
        'email' => 'sam@example.test',
        'password' => 'long-enough',
    ]);
}

function verificationUrl(AdminUser $adminUser, ?string $hash = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute('admin.verification.verify', now()->addMinutes($minutes), [
        'id' => $adminUser->getKey(),
        'hash' => $hash ?? sha1($adminUser->getEmailForVerification()),
    ]);
}

it('sends unverified users to the notice instead of the admin', function () {
    actingAs(createUnverifiedAdminUser(), 'admin');

    get(route('admin.app'))->assertRedirect(route('admin.verification.notice'));
});

it('returns 403 from the API for unverified users', function () {
    actingAs(createUnverifiedAdminUser(), 'admin');

    getJson(route('admin.api.resources.index'))
        ->assertForbidden()
        ->assertJsonPath('message', 'Verify your email address to continue.');
});

it('lets unverified users in when verification is disabled', function () {
    config()->set('admin.registration.email_verification', false);
    actingAs(createUnverifiedAdminUser(), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk();
});

it('lets verified users in', function () {
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.resources.index'))->assertOk();
});

it('shows the notice to unverified users', function () {
    actingAs(createUnverifiedAdminUser(), 'admin');

    get(route('admin.verification.notice'))->assertOk()->assertSee('sam@example.test');
});

it('redirects verified users away from the notice', function () {
    actingAs(createAdminUser(), 'admin');

    get(route('admin.verification.notice'))->assertRedirect(route('admin.app'));
});

it('sends guests from the notice to the login page', function () {
    get(route('admin.verification.notice'))->assertRedirect(route('admin.login'));
});

it('verifies the email from a valid link without a login', function () {
    $adminUser = createUnverifiedAdminUser();

    get(verificationUrl($adminUser))->assertRedirect(route('admin.app'));

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeTrue();
    assertGuest('admin');
});

it('rejects a link with the wrong hash', function () {
    $adminUser = createUnverifiedAdminUser();

    get(verificationUrl($adminUser, sha1('other@example.test')))->assertForbidden();

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects a link without a valid signature', function () {
    $adminUser = createUnverifiedAdminUser();

    get(verificationUrl($adminUser).'tampered')->assertForbidden();

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('rejects an expired link', function () {
    $adminUser = createUnverifiedAdminUser();

    get(verificationUrl($adminUser, minutes: -1))->assertForbidden();

    expect($adminUser->refresh()->hasVerifiedEmail())->toBeFalse();
});

it('returns 404 for a link to a missing user', function () {
    $adminUser = createUnverifiedAdminUser();
    $link = verificationUrl($adminUser);
    $adminUser->delete();

    get($link)->assertNotFound();
});

it('resends the verification email', function () {
    Notification::fake();
    $adminUser = createUnverifiedAdminUser();
    actingAs($adminUser, 'admin');

    post(route('admin.verification.send'))->assertRedirect();

    Notification::assertSentTo($adminUser, VerifyAdminEmail::class);
});

it('does not resend to verified users', function () {
    Notification::fake();
    actingAs(createAdminUser(), 'admin');

    post(route('admin.verification.send'))->assertRedirect(route('admin.app'));

    Notification::assertNothingSent();
});

it('sends a signed link under the admin prefix', function () {
    Notification::fake();
    $adminUser = createUnverifiedAdminUser();
    $adminUser->sendEmailVerificationNotification();

    Notification::assertSentTo($adminUser, function (VerifyAdminEmail $notification) use ($adminUser): bool {
        $link = $notification->toMail($adminUser)->actionUrl;

        expect(parse_url($link, PHP_URL_PATH))->toStartWith('/admin-app/email/verify/');

        get($link)->assertRedirect(route('admin.app'));

        return $adminUser->refresh()->hasVerifiedEmail();
    });
});
