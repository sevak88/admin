<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use WebtopUs\Admin\Roles\Roles;

class InstallCommand extends Command
{
    private const string PUBLISH_ASSETS_SCRIPT = '@php artisan vendor:publish --tag=admin-assets --ansi --force';

    /** @var string */
    protected $signature = 'admin:install
                            {--force : Overwrite the published config and the admin service provider}
                            {--without-migrations : Do not run migrations}
                            {--without-user : Do not offer to create the first admin user}
                            {--without-roles : Do not offer to turn on roles and permissions}
                            {--without-ai : Do not offer or refresh the guidelines for AI coding agents}';

    /** @var string */
    protected $description = 'Install the admin into this application';

    public function handle(Filesystem $files): int
    {
        $this->publishConfig();
        $this->publishAssets();
        $this->publishMigrations();
        $this->publishTranslations();
        $this->installServiceProvider($files);
        $this->addAssetPublishingToComposer($files);

        if (! $this->option('without-migrations')) {
            $this->runMigrations();
        }

        if (! $this->option('without-roles')) {
            $this->offerRoles($files);
        }

        if (! $this->option('without-user')) {
            $this->createFirstUser();
        }

        if (! $this->option('without-ai')) {
            $this->setUpAiAgents($files);
        }

        $this->showNextSteps();

        return self::SUCCESS;
    }

    private function publishConfig(): void
    {
        $this->callSilent('vendor:publish', [
            '--tag' => 'admin-config',
            '--force' => $this->option('force'),
        ]);

        $this->components->task('Published config/admin.php');
    }

    /**
     * Assets are always replaced, so they match the installed package version.
     */
    private function publishAssets(): void
    {
        $this->callSilent('vendor:publish', ['--tag' => 'admin-assets', '--force' => true]);

        $this->components->task('Published the admin assets');
    }

    /**
     * Existing files are kept, so running this again only adds new migrations.
     */
    private function publishMigrations(): void
    {
        $this->callSilent('vendor:publish', ['--tag' => 'admin-migrations']);

        $this->components->task('Published the migrations');
    }

    /**
     * Existing files are kept, so translated text is never overwritten.
     */
    private function publishTranslations(): void
    {
        $this->callSilent('vendor:publish', ['--tag' => 'admin-lang']);

        $this->components->task('Published the language files');
    }

    private function installServiceProvider(Filesystem $files): void
    {
        $namespace = $this->laravel->getNamespace();
        $providerPath = app_path('Providers/AdminServiceProvider.php');

        if ($this->option('force') || ! $files->exists($providerPath)) {
            $stub = $files->get(__DIR__.'/../../stubs/AdminServiceProvider.stub');

            $files->ensureDirectoryExists(dirname($providerPath));
            $files->put($providerPath, str_replace('{{ namespace }}', $namespace, $stub));
        }

        ServiceProvider::addProviderToBootstrapFile(
            "{$namespace}Providers\\AdminServiceProvider",
            $this->laravel->getBootstrapProvidersPath(),
        );

        $this->components->task('Registered the admin service provider');
    }

    /**
     * Republishes the assets after every `composer update`, so the compiled
     * frontend never falls behind the installed views and PHP code.
     *
     * The script is added once, and nothing else in composer.json changes.
     * Objects are decoded as objects so empty ones, such as `{}`, survive.
     */
    private function addAssetPublishingToComposer(Filesystem $files): void
    {
        $composerPath = base_path('composer.json');

        if (! $files->exists($composerPath)) {
            return;
        }

        $composer = json_decode($files->get($composerPath));

        if (! $composer instanceof \stdClass) {
            $this->components->warn('Could not read composer.json. Add this to its post-update-cmd scripts: '.self::PUBLISH_ASSETS_SCRIPT);

            return;
        }

        $scripts = $composer->scripts ?? new \stdClass;

        if (! $scripts instanceof \stdClass) {
            $this->components->warn('Could not read the scripts in composer.json. Add this to its post-update-cmd scripts: '.self::PUBLISH_ASSETS_SCRIPT);

            return;
        }

        /** @var list<string> $postUpdateScripts */
        $postUpdateScripts = (array) ($scripts->{'post-update-cmd'} ?? []);

        foreach ($postUpdateScripts as $script) {
            if (str_contains($script, '--tag=admin-assets')) {
                return;
            }
        }

        $postUpdateScripts[] = self::PUBLISH_ASSETS_SCRIPT;
        $scripts->{'post-update-cmd'} = $postUpdateScripts;
        $composer->scripts = $scripts;

        $files->put($composerPath, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        $this->components->task('Added asset publishing to composer.json');
    }

    private function runMigrations(): void
    {
        if (! $this->confirm('Run the database migrations now?', ! $this->laravel->isProduction())) {
            return;
        }

        $this->call('migrate', ['--force' => true]);
    }

    /**
     * Only offered on a new install, before the first account exists, so running install again
     * on an existing app never changes who can do what. The first account then gets the super role.
     */
    private function offerRoles(Filesystem $files): void
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');
        $envPath = $this->laravel->environmentFilePath();

        if (! Roles::hasTables() || ! Schema::hasTable((new $userModel)->getTable()) || $userModel::query()->exists()) {
            return;
        }

        if (! $this->input->isInteractive() || ! $this->confirm('Use roles and permissions, so each admin only gets the access you choose?', true)) {
            return;
        }

        $this->call('admin:roles');

        if ($files->exists($envPath) && ! preg_match('/^ADMIN_ROLES=/m', $files->get($envPath))) {
            $files->append($envPath, (str_ends_with($files->get($envPath), "\n") ? '' : "\n")."ADMIN_ROLES=true\n");
            $this->components->task('Added ADMIN_ROLES=true to .env');
        } elseif (! Roles::isEnabled()) {
            $this->components->warn('Set ADMIN_ROLES=true in .env to turn roles on.');
        }

        config()->set('admin.roles.enabled', true);
    }

    /**
     * Only offered when nobody can log in yet, so running install again never adds accounts.
     */
    private function createFirstUser(): void
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        if (! Schema::hasTable((new $userModel)->getTable()) || $userModel::query()->exists()) {
            return;
        }

        if (! $this->input->isInteractive() || ! $this->confirm('Create the first admin user now?', true)) {
            $this->components->warn('Create a login with: php artisan admin:make-user');

            return;
        }

        $this->call('admin:make-user');
    }

    /**
     * Refreshes the AI agent files admin:ai wrote before, so they match this version, or offers them once.
     *
     * Laravel Boost installs the same files with boost:update, so nothing is offered next to it.
     */
    private function setUpAiAgents(Filesystem $files): void
    {
        if (class_exists('Laravel\Boost\BoostServiceProvider')) {
            return;
        }

        $installed = AiCommand::installedAgents($files);

        if ($installed !== []) {
            $this->call('admin:ai', ['--agent' => $installed]);

            return;
        }

        if (! $this->input->isInteractive() || ! $this->confirm('Add guidelines for AI coding agents, such as Claude Code, Codex or Cursor?', AiCommand::detectedAgents($files) !== [])) {
            return;
        }

        $this->call('admin:ai');
    }

    private function showNextSteps(): void
    {
        $this->components->info('The admin is installed at '.route('admin.app'));
        $this->components->bulletList([
            'Add a model to the admin with: php artisan admin:resource Post',
            'Register plugins in app/Providers/AdminServiceProvider.php',
            class_exists('Laravel\Boost\BoostServiceProvider')
                ? 'Give AI agents the admin\'s guidelines and skill with: php artisan boost:update'
                : 'Give AI agents the admin\'s guidelines and skill with: php artisan admin:ai',
        ]);
    }
}
