<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Sevak88\Admin\Http\Middleware\SetAdminLocale;
use Sevak88\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

beforeEach(function () {
    configureHostApplication();
    config()->set('admin.locales', ['en' => 'English', 'fr' => 'Français']);

    File::ensureDirectoryExists(public_path('vendor/admin'));
    File::put(public_path('vendor/admin/admin.js'), 'admin');
    File::ensureDirectoryExists(lang_path('vendor/admin/fr'));
    File::put(lang_path('vendor/admin/fr/auth.php'), "<?php return ['log_in' => 'Se connecter', 'failed' => 'Identifiants incorrects.'];");
    File::put(lang_path('vendor/admin/fr/ui.php'), "<?php return ['edit' => 'Modifier'];");
});

afterEach(function () {
    File::deleteDirectory(public_path('vendor/admin'));
    File::deleteDirectory(lang_path('vendor/admin'));
    app()->setLocale('en');
});

it('lists only English by default', function () {
    $defaults = require __DIR__.'/../../../config/admin.php';

    expect($defaults['locales'])->toBe(['en' => 'English']);
});

it('remembers a chosen locale and returns to the same page', function () {
    from('/admin-app/login')
        ->post(route('admin.locale.update'), ['locale' => 'fr'])
        ->assertRedirect('/admin-app/login')
        ->assertSessionHas(SetAdminLocale::SESSION_KEY, 'fr');
});

it('falls back to the admin home without a previous page', function () {
    post(route('admin.locale.update'), ['locale' => 'fr'])->assertRedirect(route('admin.app'));
});

it('rejects a locale that is not in the config', function (mixed $locale) {
    post(route('admin.locale.update'), ['locale' => $locale])
        ->assertSessionHasErrors('locale')
        ->assertSessionMissing(SetAdminLocale::SESSION_KEY);
})->with(['de', '', '../../etc/passwd', 'fr/../en']);

it('translates the login page with the chosen locale', function () {
    withSession([SetAdminLocale::SESSION_KEY => 'fr'])
        ->get(route('admin.login'))
        ->assertSee('Se connecter')
        ->assertSee('lang="fr"', false);
});

it('translates server messages with the chosen locale', function () {
    createAdminUser();

    withSession([SetAdminLocale::SESSION_KEY => 'fr'])
        ->post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'Identifiants incorrects.']);
});

it('passes the locale and its strings to the frontend', function () {
    actingAs(User::named('viewer'), 'admin');

    withSession([SetAdminLocale::SESSION_KEY => 'fr'])
        ->get(route('admin.app'))
        ->assertViewHas('config.locale', 'fr')
        ->assertViewHas('config.locales', ['en' => 'English', 'fr' => 'Français'])
        ->assertViewHas('config.translations.edit', 'Modifier')
        ->assertViewHas('config.translations.delete', 'Delete')
        ->assertSee('lang="fr"', false);
});

it('ignores a saved locale that was removed from the config', function () {
    config()->set('admin.locales', ['en' => 'English']);

    withSession([SetAdminLocale::SESSION_KEY => 'fr'])->get(route('admin.login'));

    expect(app()->getLocale())->toBe('en');
});

it('leaves the host application locale alone', function () {
    Route::middleware('web')->get('/host-page', fn (): string => app()->getLocale());

    withSession([SetAdminLocale::SESSION_KEY => 'fr'])
        ->get('/host-page')
        ->assertSeeText('en');
});

it('shows the selector on the login page when several locales are listed', function () {
    get(route('admin.login'))
        ->assertSee('id="admin-locale"', false)
        ->assertSee('Français');
});

it('hides the selector with one locale', function () {
    config()->set('admin.locales', ['en' => 'English']);

    get(route('admin.login'))->assertDontSee('id="admin-locale"', false);
});

it('marks the current locale as selected', function () {
    withSession([SetAdminLocale::SESSION_KEY => 'fr'])
        ->get(route('admin.login'))
        ->assertSee('value="fr" selected', false);
});

it('loads the admin script on the login page to show the admin dropdown', function () {
    get(route('admin.login'))
        ->assertSee('data-admin-locale-switcher', false)
        ->assertSee('vendor/admin/admin.js?v='.md5_file(public_path('vendor/admin/admin.js')), false)
        ->assertSee('window.AdminConfig', false);
});

it('loads the admin script without the dropdown on the login page with one locale', function () {
    config()->set('admin.locales', ['en' => 'English']);

    get(route('admin.login'))
        ->assertSee('vendor/admin/admin.js', false)
        ->assertDontSee('data-admin-locale-switcher', false);
});

it('sends the auth pages translations and the current locale', function () {
    $config = guestFrontendConfig(withSession([SetAdminLocale::SESSION_KEY => 'fr'])->get(route('admin.login'))->getContent());

    expect($config['locale'])->toBe('fr')
        ->and($config['locales'])->toBe(['en' => 'English', 'fr' => 'Français'])
        ->and($config['localeUrl'])->toBe(route('admin.locale.update'))
        ->and($config['translations']['edit'])->toBe('Modifier');
});

it('never shows the host user on the auth pages', function () {
    actingAs(User::named('Host Person'), 'web');

    $response = get(route('admin.login'));

    expect(guestFrontendConfig($response->getContent())['userName'])->toBeNull();
    $response->assertDontSee('Host Person');
});

/**
 * Read `window.AdminConfig` from a page, which `Js::from()` writes as an escaped JSON string.
 *
 * @return array<string, mixed>
 */
function guestFrontendConfig(string|false $content): array
{
    preg_match("/window\\.AdminConfig = JSON\\.parse\\('(.*?)'\\);/", (string) $content, $matches);

    return json_decode(json_decode('"'.($matches[1] ?? '').'"'), true) ?? [];
}
