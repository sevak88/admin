<?php

use Illuminate\Support\Facades\File;
use WebtopUs\Admin\Console\AiCommand;
use WebtopUs\Admin\Models\AdminUser;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;

beforeEach(function () {
    $this->originalProviders = File::get(app()->getBootstrapProvidersPath());
    $this->originalComposer = File::get(base_path('composer.json'));
});

afterEach(function () {
    File::put(app()->getBootstrapProvidersPath(), $this->originalProviders);
    File::put(base_path('composer.json'), $this->originalComposer);
    File::delete([config_path('admin.php'), app_path('Providers/AdminServiceProvider.php')]);
    File::deleteDirectory(public_path('vendor/admin'));
    File::delete(File::glob(database_path('migrations/*admin_users*')));
    File::delete(File::glob(database_path('migrations/*admin_roles*')));
    File::deleteDirectory(lang_path('vendor/admin'));
});

it('publishes the config and assets', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    expect(config_path('admin.php'))->toBeFile()
        ->and(public_path('vendor/admin/admin.js'))->toBeFile()
        ->and(public_path('vendor/admin/admin.css'))->toBeFile();
});

it('publishes the migrations with their original names', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    expect(database_path('migrations/2026_11_02_000000_create_admin_users_table.php'))->toBeFile()
        ->and(database_path('migrations/2026_11_02_000001_add_email_verified_at_to_admin_users_table.php'))->toBeFile();
});

it('keeps customised migrations and adds no duplicates when run again', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    $migrationPath = database_path('migrations/2026_11_02_000000_create_admin_users_table.php');
    File::append($migrationPath, '// customised');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    expect(File::get($migrationPath))->toContain('// customised')
        ->and(File::glob(database_path('migrations/*admin_users*')))->toHaveCount(3);
});

it('restores a migration added by a package update when run again', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    $newerMigration = database_path('migrations/2026_11_02_000001_add_email_verified_at_to_admin_users_table.php');
    File::delete($newerMigration);

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    expect($newerMigration)->toBeFile();
});

it('publishes the language files and keeps translated text when run again', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    $languageFile = lang_path('vendor/admin/en/ui.php');

    expect($languageFile)->toBeFile();

    File::append($languageFile, '// translated');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    expect(File::get($languageFile))->toContain('// translated');
});

it('creates and registers the service provider', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    expect(File::get(app_path('Providers/AdminServiceProvider.php')))
        ->toContain('namespace App\Providers;')
        ->toContain('Resource classes in app/Admin are found automatically')
        ->and(File::get(app()->getBootstrapProvidersPath()))
        ->toContain('App\Providers\AdminServiceProvider::class');
});

it('keeps existing files and registers the provider once when run again', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    File::put(config_path('admin.php'), '<?php return ["path" => "custom"];');
    File::put(app_path('Providers/AdminServiceProvider.php'), '<?php // customised');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    expect(File::get(config_path('admin.php')))->toContain('custom')
        ->and(File::get(app_path('Providers/AdminServiceProvider.php')))->toContain('customised')
        ->and(substr_count(File::get(app()->getBootstrapProvidersPath()), 'AdminServiceProvider'))->toBe(1);
});

it('overwrites published files with the force option', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    File::put(config_path('admin.php'), '<?php return ["path" => "custom"];');
    File::put(app_path('Providers/AdminServiceProvider.php'), '<?php // customised');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true, '--force' => true]);

    expect(File::get(config_path('admin.php')))->not->toContain('custom')
        ->and(File::get(app_path('Providers/AdminServiceProvider.php')))->not->toContain('customised');
});

it('refreshes stale assets when run again', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    File::put(public_path('vendor/admin/admin.js'), 'stale');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true]);

    expect(File::get(public_path('vendor/admin/admin.js')))->not->toBe('stale');
});

it('adds asset publishing to the composer post-update scripts once', function () {
    File::put(base_path('composer.json'), json_encode([
        ...json_decode($this->originalComposer, true),
        'name' => 'host/app',
        'config' => ['allow-plugins' => new stdClass],
        'scripts' => ['post-update-cmd' => ['@php artisan vendor:publish --tag=laravel-assets --ansi --force']],
    ]));

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    $composerJson = File::get(base_path('composer.json'));
    $composer = json_decode($composerJson, true);

    expect($composer['scripts']['post-update-cmd'])->toBe([
        '@php artisan vendor:publish --tag=laravel-assets --ansi --force',
        '@php artisan vendor:publish --tag=admin-assets --ansi --force',
    ])
        ->and($composer['name'])->toBe('host/app')
        ->and($composerJson)->toContain('"allow-plugins": {}');
});

it('adds the post-update scripts when composer.json has none', function () {
    $composer = json_decode($this->originalComposer, true);
    unset($composer['scripts']);
    File::put(base_path('composer.json'), json_encode($composer));

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])->assertSuccessful();

    expect(json_decode(File::get(base_path('composer.json')), true)['scripts']['post-update-cmd'])
        ->toBe(['@php artisan vendor:publish --tag=admin-assets --ansi --force']);
});

it('leaves an unreadable composer.json alone and explains what to add', function () {
    app()->getNamespace();
    File::put(base_path('composer.json'), '{ not json');

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])
        ->expectsOutputToContain('Could not read composer.json')
        ->assertSuccessful();

    expect(File::get(base_path('composer.json')))->toBe('{ not json');
});

it('runs migrations after confirmation', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true])
        ->expectsConfirmation('Run the database migrations now?', 'yes')
        ->assertSuccessful();
});

it('skips migrations when declined', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true])
        ->expectsConfirmation('Run the database migrations now?', 'no')
        ->assertSuccessful();
});

it('offers to create the first admin user', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-migrations' => true])
        ->expectsConfirmation('Create the first admin user now?', 'yes')
        ->expectsQuestion('Name', 'Sam')
        ->expectsQuestion('Email', 'sam@example.test')
        ->expectsQuestion('Password', 'long-enough')
        ->assertSuccessful();

    expect(AdminUser::query()->sole()->email)->toBe('sam@example.test');
});

it('does not offer another user when one exists', function () {
    createAdminUser();

    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-migrations' => true])
        ->doesntExpectOutputToContain('Create a login with')
        ->assertSuccessful();

    assertDatabaseCount('admin_users', 1);
});

it('explains how to create a login when declined', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-migrations' => true])
        ->expectsConfirmation('Create the first admin user now?', 'no')
        ->expectsOutputToContain('php artisan admin:make-user')
        ->assertSuccessful();

    assertDatabaseCount('admin_users', 0);
});

it('shows where the admin is installed', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-roles' => true, '--without-user' => true, '--without-migrations' => true])
        ->expectsOutputToContain('The admin is installed at')
        ->assertSuccessful();
});

it('offers roles on a new install, so the first account becomes a super admin', function () {
    artisan('admin:install', ['--without-ai' => true, '--without-migrations' => true])
        ->expectsConfirmation('Use roles and permissions, so each admin only gets the access you choose?', 'yes')
        ->expectsConfirmation('Create the first admin user now?', 'yes')
        ->expectsQuestion('Name', 'Sam')
        ->expectsQuestion('Email', 'sam@example.test')
        ->expectsQuestion('Password', 'long-enough')
        ->assertSuccessful();

    expect(config('admin.roles.enabled'))->toBeTrue()
        ->and(AdminUser::query()->sole()->isSuperAdmin())->toBeTrue();
});

it('does not offer roles once an admin exists', function () {
    createAdminUser();

    artisan('admin:install', ['--without-ai' => true, '--without-migrations' => true])
        ->doesntExpectOutputToContain('Use roles and permissions')
        ->assertSuccessful();

    expect(config('admin.roles.enabled'))->toBeFalse();
});

describe('AI agent files', function () {
    beforeEach(fn () => removeAgentFiles());
    afterEach(fn () => removeAgentFiles());

    it('offers them, and writes them for the agents chosen', function () {
        artisan('admin:install', ['--without-roles' => true, '--without-user' => true, '--without-migrations' => true])
            ->expectsConfirmation('Add guidelines for AI coding agents, such as Claude Code, Codex or Cursor?', 'yes')
            ->expectsChoice('Which AI agents does this project use?', ['claude'], array_map(fn (array $agent): string => $agent['label'], AiCommand::AGENTS))
            ->assertSuccessful();

        expect(base_path('CLAUDE.md'))->toBeFile()
            ->and(base_path('.claude/skills/webtop-us-admin/SKILL.md'))->toBeFile();
    });

    it('writes nothing when declined', function () {
        artisan('admin:install', ['--without-roles' => true, '--without-user' => true, '--without-migrations' => true])
            ->expectsConfirmation('Add guidelines for AI coding agents, such as Claude Code, Codex or Cursor?', 'no')
            ->expectsOutputToContain('php artisan admin:ai')
            ->assertSuccessful();

        expect(base_path('AGENTS.md'))->not->toBeFile()
            ->and(base_path('CLAUDE.md'))->not->toBeFile();
    });

    it('refreshes the files of agents set up before, without asking', function () {
        artisan('admin:ai', ['--agent' => ['cursor', 'gemini']])->assertSuccessful();
        File::put(base_path('.cursor/skills/webtop-us-admin/SKILL.md'), 'old');

        artisan('admin:install', ['--without-roles' => true, '--without-user' => true, '--without-migrations' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(File::get(base_path('.cursor/skills/webtop-us-admin/SKILL.md')))->toBe(File::get(AiCommand::sourcePath('skills/webtop-us-admin/SKILL.md')))
            ->and(base_path('.agents'))->not->toBeDirectory()
            ->and(base_path('.claude'))->not->toBeDirectory();
    });

    it('neither asks nor writes without interaction on a project not set up', function () {
        artisan('admin:install', ['--without-roles' => true, '--without-user' => true, '--without-migrations' => true, '--no-interaction' => true])
            ->assertSuccessful();

        expect(base_path('AGENTS.md'))->not->toBeFile();
    });
});
