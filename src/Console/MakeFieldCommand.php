<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use WebtopUs\Admin\Console\Concerns\RegistersCustomComponents;

/**
 * Create a new field type in the host: its PHP class and a starter Vue component in the shared build.
 */
class MakeFieldCommand extends Command
{
    use RegistersCustomComponents;

    /** @var string */
    protected $signature = 'admin:field
                            {name : The field class name, such as StarRating}
                            {--force : Overwrite the field class and component when they exist}';

    /** @var string */
    protected $description = 'Create a new admin field type, with its PHP class and Vue component';

    public function handle(Filesystem $files): int
    {
        $class = Str::of($this->argument('name'))->studly()->replaceEnd('Field', '')->toString();

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->components->error('Use a plain class name, such as StarRating.');

            return self::FAILURE;
        }

        $component = Str::kebab($class);

        if (in_array($component, $this->coreComponents($files), true)) {
            $this->components->error("The admin already has a [{$component}] field. Pick another name, or run php artisan admin:publish fields/{$component} to change the built-in one.");

            return self::FAILURE;
        }

        $namespace = rtrim((string) (config('admin.resources.namespace') ?? $this->laravel->getNamespace().'Admin'), '\\').'\\Fields';
        $classPath = rtrim((string) (config('admin.resources.path') ?? app_path('Admin')), '/')."/Fields/{$class}.php";
        $componentPath = resource_path("admin/fields/{$class}Field.vue");

        $existing = array_filter([$classPath, $componentPath], fn (string $path): bool => $files->exists($path));

        if ($existing !== [] && ! $this->option('force')) {
            foreach ($existing as $path) {
                $this->components->error("[{$this->relativePath($path)}] already exists. Nothing was created. Pass --force to overwrite it.");
            }

            return self::FAILURE;
        }

        $replacements = ['{{ namespace }}' => $namespace, '{{ class }}' => $class, '{{ component }}' => $component];

        $this->writeStub($files, 'Field.stub', $classPath, $replacements);
        $this->writeStub($files, 'FieldComponent.stub', $componentPath, $replacements);
        $this->registerComponent($files, 'field', $component, "{$class}Field");

        $this->showNextSteps("{$namespace}\\{$class}", $class);

        return self::SUCCESS;
    }

    /**
     * The names of the built-in field components, which a new field must not take over.
     *
     * @return list<string>
     */
    private function coreComponents(Filesystem $files): array
    {
        return array_values(array_map(
            fn (string $path): string => Str::kebab(Str::beforeLast(basename($path), 'Field.vue')),
            $files->glob(__DIR__.'/../../resources/js/fields/*Field.vue') ?: [],
        ));
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function writeStub(Filesystem $files, string $stub, string $path, array $replacements): void
    {
        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, strtr($files->get(__DIR__."/../../stubs/{$stub}"), $replacements));

        $this->components->info("Created [{$this->relativePath($path)}].");
    }

    private function showNextSteps(string $fullClass, string $class): void
    {
        $this->warnAboutListedEntry();

        $this->components->info('Fill in both files, then build the component. The admin loads the result automatically.');
        $this->components->bulletList([
            "Use it in a resource's fields(): {$class}::make('Label'), importing {$fullClass}",
            'Install the build tools once: npm install --save-dev vite @vitejs/plugin-vue vue',
            'Build after each change: npx vite build --config resources/admin/vite.config.js',
            'Or rebuild on every save: npx vite build --watch --config resources/admin/vite.config.js',
        ]);
    }

    private function relativePath(string $path): string
    {
        return Str::after($path, rtrim(base_path(), '/').'/');
    }
}
