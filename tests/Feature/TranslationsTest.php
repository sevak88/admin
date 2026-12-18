<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use WebtopUs\Admin\Notifications\VerifyAdminEmail;
use WebtopUs\Admin\Support\Translations;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    File::ensureDirectoryExists(lang_path('vendor/admin/fr'));
});

afterEach(function () {
    File::deleteDirectory(lang_path('vendor/admin'));
    app()->setLocale('en');
});

function writeFrench(string $file, array $lines): void
{
    File::put(lang_path("vendor/admin/fr/{$file}.php"), '<?php return '.var_export($lines, true).';');
}

it('ships every frontend string the screens use', function () {
    $source = collect(File::allFiles(__DIR__.'/../../resources/js'))
        ->map(fn ($file): string => $file->getContents())
        ->implode("\n");

    preg_match_all("/\bt\('([a-z_]+)'/", $source, $matches);

    $usedKeys = collect($matches[1])
        ->merge(['edit_named', 'create_named'])
        ->unique();

    expect($usedKeys->diff(array_keys(Translations::forFrontend()))->values()->all())->toBe([]);
});

it('uses a published translation for the current locale', function () {
    writeFrench('ui', ['edit' => 'Modifier']);
    app()->setLocale('fr');

    expect(Translations::forFrontend()['edit'])->toBe('Modifier');
});

it('falls back to English for keys a language is missing', function () {
    writeFrench('ui', ['edit' => 'Modifier']);
    app()->setLocale('fr');

    expect(Translations::forFrontend()['delete'])->toBe('Delete');
});

it('returns English for a locale with no translation file', function () {
    app()->setLocale('de');

    expect(Translations::forFrontend()['edit'])->toBe('Edit');
});

it('passes the strings to the frontend', function () {
    configureHostApplication();
    File::ensureDirectoryExists(public_path('vendor/admin'));
    File::put(public_path('vendor/admin/admin.js'), 'admin');
    writeFrench('ui', ['edit' => 'Modifier']);
    app()->setLocale('fr');
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))
        ->assertViewHas('config.translations.edit', 'Modifier')
        ->assertViewHas('config.translations.delete', 'Delete');

    File::deleteDirectory(public_path('vendor/admin'));
});

it('translates the login page', function () {
    writeFrench('auth', ['log_in' => 'Se connecter']);
    app()->setLocale('fr');

    get(route('admin.login'))->assertSee('Se connecter');
});

it('translates server messages', function () {
    createAdminUser();
    writeFrench('auth', ['failed' => 'Identifiants incorrects.']);
    app()->setLocale('fr');

    post(route('admin.login.store'), ['email' => 'admin@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'Identifiants incorrects.']);
});

it('translates the verification email', function () {
    $adminUser = createAdminUser();
    writeFrench('mail', ['verify_subject' => 'Vérifiez votre adresse']);
    app()->setLocale('fr');

    $mail = (new VerifyAdminEmail)->toMail($adminUser);

    expect($mail->subject)->toBe('Vérifiez votre adresse');
});

it('keeps English text for keys a published file does not override', function () {
    expect(Lang::get('admin::ui.edit'))->toBe('Edit');
});
