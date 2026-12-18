<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use WebtopUs\Admin\Console\Concerns\RegistersCustomComponents;
use WebtopUs\Admin\Screens\Screen;
use WebtopUs\Admin\Screens\ScreenView;

/**
 * Create a starter view for a resource's screen: a Vue component in the shared build, or a Blade view.
 */
class MakeViewCommand extends Command
{
    use RegistersCustomComponents;

    /** @var string */
    protected $signature = 'admin:view
                            {path : The view as views() names it: orders/Show.vue for Vue, admin.orders.show for Blade}
                            {--force : Overwrite the view when it exists}';

    /** @var string */
    protected $description = 'Create a Vue or Blade view to replace a screen of a resource';

    public function handle(Filesystem $files): int
    {
        $path = trim($this->argument('path'));

        if (preg_match('~^[A-Za-z0-9_-]+([./][A-Za-z0-9_-]+)*$~', $path) !== 1) {
            $this->components->error('Use a path such as orders/Show.vue for Vue, or admin.orders.show for Blade.');

            return self::FAILURE;
        }

        $view = ScreenView::from($path);
        $file = $view->isVue ? $view->componentPath() : resource_path('views/'.str_replace('.', '/', $view->name).'.blade.php');

        if ($files->exists($file) && ! $this->option('force')) {
            $this->components->error("[{$this->relativePath($file)}] already exists. Nothing was created. Pass --force to overwrite it.");

            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($file));
        $files->copy(__DIR__.'/../../stubs/'.($view->isVue ? 'ScreenView.vue.stub' : 'ScreenView.blade.stub'), $file);
        $this->components->info("Created [{$this->relativePath($file)}].");

        if ($view->isVue) {
            $this->registerViews($files);
        }

        // A file named after a screen, such as orders/Edit.vue, is most likely meant for it.
        $screen = Screen::tryFrom(Str::lower(Str::afterLast(str_replace('/', '.', $view->name), '.'))) ?? Screen::Show;

        $this->components->info('Name it in the resource, for the screen it replaces: index, create, show, edit or history.');
        $this->components->bulletList([
            "public function views(): array { return ['{$screen->value}' => '{$path}']; }",
            ...($view->isVue ? [
                'Install the build tools once: npm install --save-dev vite @vitejs/plugin-vue vue',
                'Build after each change: npx vite build --config resources/admin/vite.config.js',
            ] : []),
        ]);

        return self::SUCCESS;
    }

    private function relativePath(string $path): string
    {
        return Str::after($path, rtrim(base_path(), '/').'/');
    }
}
