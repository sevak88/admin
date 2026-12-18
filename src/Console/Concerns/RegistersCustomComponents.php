<?php

namespace WebtopUs\Admin\Console\Concerns;

use Illuminate\Filesystem\Filesystem;

/**
 * The shared build in resources/admin, which compiles published and new components into dist/custom.js.
 */
trait RegistersCustomComponents
{
    private bool $hasListedEntry = false;

    /**
     * Create the build config and the entry file on first use, and register the component in an older entry file.
     *
     * The entry file finds published fields and parts by file name, so deleting a file unregisters it. Entry files
     * created before that list each component, so new components are still added to them one by one.
     */
    private function registerComponent(Filesystem $files, string $type, string $name, string $component): void
    {
        $configPath = resource_path('admin/vite.config.js');
        $entryPath = resource_path('admin/index.js');

        if (! $files->exists($configPath)) {
            $files->copy(__DIR__.'/../../../stubs/custom/vite.config.js', $configPath);
        }

        if (! $files->exists($entryPath)) {
            $files->copy(__DIR__.'/../../../stubs/custom/index.js', $entryPath);

            return;
        }

        $entry = $files->get($entryPath);

        // The views folder is found by file name in older entry files too, so look for the fields folder.
        if (str_contains($entry, './fields/*')) {
            return;
        }

        $directory = match ($type) {
            'part' => 'parts',
            'widget' => 'widgets',
            default => 'fields',
        };

        if (! str_contains($entry, "./{$directory}/{$component}.vue")) {
            $files->put($entryPath, $entry."import {$component} from './{$directory}/{$component}.vue';\nwindow.Admin.{$type}('{$name}', {$component});\n");
        }

        $this->hasListedEntry = true;
    }

    /**
     * Create the build config and the entry file on first use, and make an entry file from before views register them.
     */
    private function registerViews(Filesystem $files): void
    {
        $configPath = resource_path('admin/vite.config.js');
        $entryPath = resource_path('admin/index.js');

        if (! $files->exists($configPath)) {
            $files->copy(__DIR__.'/../../../stubs/custom/vite.config.js', $configPath);
        }

        if (! $files->exists($entryPath)) {
            $files->copy(__DIR__.'/../../../stubs/custom/index.js', $entryPath);

            return;
        }

        if (! str_contains($files->get($entryPath), './views/')) {
            $files->append($entryPath, <<<'JS'

            // Every views/**/*.vue file can be named in a resource's views(), such as orders/Show.vue.
            for (const [path, component] of Object.entries(import.meta.glob('./views/**/*.vue', { eager: true, import: 'default' }))) {
                window.Admin.view(path.slice('./views/'.length), component);
            }

            JS);
        }
    }

    /**
     * Explain how to switch an entry file that lists each component to the one that finds them by file name.
     */
    private function warnAboutListedEntry(): void
    {
        if ($this->hasListedEntry) {
            $this->components->warn('resources/admin/index.js lists each component, so deleting a published file breaks the build until you remove its lines. The package now creates an entry file that finds them by file name: delete index.js, publish again to create it, and move any lines of your own into it.');
        }
    }
}
