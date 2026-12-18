<?php

namespace WebtopUs\Admin\Tests;

use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Backup\BackupServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use WebtopUs\Admin\AdminServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * Get the package providers to load for each test.
     *
     * @return array<int, class-string<ServiceProvider>>
     */
    protected function getPackageProviders($app): array
    {
        return [
            AdminServiceProvider::class,
            MediaLibraryServiceProvider::class,
            BackupServiceProvider::class,
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }
}
