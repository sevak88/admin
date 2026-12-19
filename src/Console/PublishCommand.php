<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use WebtopUs\Admin\Console\Concerns\RegistersCustomComponents;

use function Laravel\Prompts\multisearch;

class PublishCommand extends Command
{
    use RegistersCustomComponents;

    /** Declarations a published field uses in place of the package's internal modules. */
    private const STANDALONE_HEADER = <<<'TS'

    const { AppCheckbox, AppDatePicker, AppFileManager, AppPasswordInput, AppSelect, fieldOptionPage, generateSlug, inputClasses, relationOptionPage, t, uploadFile, useRoute } = window.Admin;

    interface FieldDefinition {
        attribute: string;
        label: string;
        component: string;
        readonly: boolean;
        meta: Record<string, unknown>;
    }

    interface FieldOption {
        id: string | number;
        title: string;
    }

    interface FieldOptionPage {
        options: FieldOption[];
        hasMore: boolean;
    }

    interface StoredFile {
        path: string;
        name: string;
        url: string;
    }

    interface FieldProps {
        field: FieldDefinition;
        mode: 'index' | 'detail' | 'form';
        modelValue: unknown;
        displayValue?: string;
        inputId?: string;
        describedBy?: string;
        invalid?: boolean;
    }

    TS;

    /** Fields that depend on a separately built file, internal components or API calls missing from window.Admin, so a published copy could not build, or that the form never draws. */
    public const UNPUBLISHABLE_FIELDS = ['AddressField', 'BelongsToManyPivotField', 'DateRangeField', 'HasManyField', 'HasOneField', 'HiddenField', 'IconField', 'KeyValueField', 'LocationField', 'MarkdownField', 'MediaField', 'RepeaterField', 'RichTextField', 'TagsField'];

    /** Records the package version of each published file, so later runs can tell when the package changed it. */
    public const MANIFEST = 'admin/published.json';

    private const INTERNAL_IMPORT_PATTERN = "/^import .* from '(@\/.*|vue-router)';\n/m";

    /** An import a screen part takes from window.Admin instead: the default or named bindings, and whether it is type only. */
    private const PART_IMPORT_PATTERN = "/^import (type )?(.+) from '(?:@\/[^']+|vue-router)';\n/m";

    /** @var array<string, string> */
    private const LANGUAGE_DESCRIPTIONS = [
        'auth' => 'Text of the login, registration, password and verification pages',
        'files' => 'File manager messages',
        'mail' => 'Text of the verification and password reset emails',
        'ui' => 'Text of the admin screens',
    ];

    /** @var string */
    protected $signature = 'admin:publish
                            {items?* : What to publish, such as views/login, parts/sidebar, widgets/metric or fields/text}
                            {--list : List everything that can be published, with its status}
                            {--force : Overwrite files that already exist}';

    /** Whether a component was added to an entry file that lists each one, rather than finding them by name. */
    /** @var string */
    protected $description = 'Publish parts of the admin so they can be customised';

    public function handle(Filesystem $files): int
    {
        $items = $this->items($files);
        $manifest = $this->manifest($files);

        /** @var list<string> $requested */
        $requested = $this->argument('items');

        if ($requested === [] && ($this->option('list') || ! $this->input->isInteractive())) {
            $this->showList($files, $items, $manifest);

            return self::SUCCESS;
        }

        if ($requested === []) {
            $requested = $this->pick($files, $items, $manifest);

            if ($requested === []) {
                return self::SUCCESS;
            }
        }

        $selected = [];

        foreach ($requested as $item) {
            $matches = array_filter(
                $items,
                fn (string $name): bool => $name === $item || str_starts_with($name, rtrim($item, '/').'/'),
                ARRAY_FILTER_USE_KEY,
            );

            if ($matches === []) {
                $this->components->error("Nothing to publish for [{$item}]. Run php artisan admin:publish --list to see the list.");

                return self::FAILURE;
            }

            $selected += $matches;
        }

        $hasPublishedField = false;

        foreach ($selected as $name => $details) {
            if ($this->publish($files, $name, $details, $manifest)) {
                $hasPublishedField = $hasPublishedField || $details['type'] !== 'file';
            }
        }

        $this->saveManifest($files, $manifest);

        if ($hasPublishedField) {
            $this->showFieldBuildSteps();
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{type: string, source: string, target: string, description: string}  $details
     * @param  array<string, string>  $manifest
     */
    private function publish(Filesystem $files, string $name, array $details, array &$manifest): bool
    {
        $target = $details['target'];

        if ($files->exists($target) && ! $this->option('force')) {
            $this->components->warn("Kept [{$this->relativePath($target)}]. Use --force to overwrite it.");

            if ($details['type'] === 'file') {
                return false;
            }

            // A kept component still needs the build files, which may have been deleted since.
            $this->registerComponent($files, $details['type'], Str::after($name, '/'), basename($target, '.vue'));

            return true;
        }

        $contents = $this->contents($files, $details);

        $files->ensureDirectoryExists(dirname($target));
        $files->put($target, $contents);
        $manifest[$this->relativePath($target)] = sha1($contents);

        if ($details['type'] !== 'file') {
            $this->registerComponent($files, $details['type'], Str::after($name, '/'), basename($target, '.vue'));
        }

        $this->components->task("Published {$this->relativePath($target)}");

        return true;
    }

    /**
     * The text a published copy starts with.
     *
     * @param  array{type: string, source: string, target: string, description: string}  $details
     */
    private function contents(Filesystem $files, array $details): string
    {
        $source = $files->get($details['source']);

        return match ($details['type']) {
            'field' => $this->toStandaloneField($source),
            'part', 'widget' => $this->toStandalonePart($source),
            default => $source,
        };
    }

    /**
     * The published items whose package version changed since they were published, for admin:doctor.
     *
     * @return list<string>
     */
    public function outdatedItems(Filesystem $files): array
    {
        $manifest = $this->manifest($files);

        return array_keys(array_filter(
            $this->items($files),
            fn (array $details): bool => $this->status($files, $details, $manifest) === 'outdated',
        ));
    }

    /**
     * Whether an item is published, and how its copy compares with the package.
     *
     * @param  array{type: string, source: string, target: string, description: string}  $details
     * @param  array<string, string>  $manifest
     */
    private function status(Filesystem $files, array $details, array $manifest): ?string
    {
        if (! $files->exists($details['target'])) {
            return null;
        }

        $current = $this->contents($files, $details);

        if ($files->get($details['target']) === $current) {
            return 'unchanged';
        }

        $published = $manifest[$this->relativePath($details['target'])] ?? null;

        return $published !== null && $published !== sha1($current) ? 'outdated' : 'customised';
    }

    /**
     * @param  array<string, array{type: string, source: string, target: string, description: string}>  $items
     * @param  array<string, string>  $manifest
     */
    private function showList(Filesystem $files, array $items, array $manifest): void
    {
        $outdated = [];
        $group = null;

        foreach ($items as $name => $details) {
            if (Str::before($name, '/') !== $group) {
                $group = Str::before($name, '/');
                $this->newLine();
                $this->components->twoColumnDetail("<fg=green;options=bold>{$group}</>", '<fg=gray>Status</>');
            }

            $status = $this->status($files, $details, $manifest);

            if ($status === 'outdated') {
                $outdated[] = $name;
            }

            $this->components->twoColumnDetail(
                "{$name} <fg=gray>{$details['description']}</>",
                match ($status) {
                    'unchanged' => '<fg=gray>published, unchanged</>',
                    'customised' => '<fg=green>customised</>',
                    'outdated' => '<fg=yellow>changed in the package</>',
                    default => '',
                },
            );
        }

        $this->newLine();

        if ($outdated !== []) {
            $this->components->warn('The package changed '.count($outdated).' item(s) since you published them. Compare your copy with the package, then publish again with --force or update it by hand.');
        }
    }

    /**
     * Ask which items to publish, searching names and descriptions.
     *
     * @param  array<string, array{type: string, source: string, target: string, description: string}>  $items
     * @param  array<string, string>  $manifest
     * @return list<string>
     */
    private function pick(Filesystem $files, array $items, array $manifest): array
    {
        $labels = [];

        foreach ($items as $name => $details) {
            $status = $this->status($files, $details, $manifest);
            $labels[$name] = "{$name}: {$details['description']}".($status === null ? '' : " ({$status})");
        }

        $picked = multisearch(
            label: 'What would you like to publish?',
            options: fn (string $search): array => array_filter(
                $labels,
                fn (string $label): bool => $search === '' || str_contains(Str::lower($label), Str::lower($search)),
            ),
            placeholder: 'Search, such as login, sidebar or text',
            scroll: 12,
            hint: 'Space selects, Enter publishes.',
        );

        return array_map('strval', array_values($picked));
    }

    /**
     * @return array<string, string>
     */
    private function manifest(Filesystem $files): array
    {
        $path = resource_path(self::MANIFEST);

        if (! $files->exists($path)) {
            return [];
        }

        $manifest = json_decode($files->get($path), true);

        return is_array($manifest) ? array_filter($manifest, 'is_string') : [];
    }

    /**
     * @param  array<string, string>  $manifest
     */
    private function saveManifest(Filesystem $files, array $manifest): void
    {
        if ($manifest === []) {
            return;
        }

        ksort($manifest);

        $files->ensureDirectoryExists(dirname(resource_path(self::MANIFEST)));
        $files->put(resource_path(self::MANIFEST), json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    /**
     * Rewrite a core field to use only the public window.Admin API, so it builds outside the package.
     */
    private function toStandaloneField(string $source): string
    {
        $source = (string) preg_replace(self::INTERNAL_IMPORT_PATTERN, '', $source);
        $source = str_replace('<script setup lang="ts">', '<script setup lang="ts">'.self::STANDALONE_HEADER, $source);
        $source = str_replace('api.fieldOptionPage(', 'fieldOptionPage(', $source);
        $source = str_replace('api.relationOptionPage(', 'relationOptionPage(', $source);
        $source = str_replace('api.uploadFile(', 'uploadFile(', $source);
        $source = str_replace('api.generateSlug(', 'generateSlug(', $source);

        return str_replace('(error as ApiError)', '(error as Error)', $source);
    }

    /**
     * Rewrite a screen part to take its imports from window.Admin, so it builds outside the package.
     *
     * Parts declare their prop types in the file and import only names window.Admin has, so each
     * removed import becomes one destructured member.
     */
    private function toStandalonePart(string $source): string
    {
        $members = [];

        $source = (string) preg_replace_callback(self::PART_IMPORT_PATTERN, function (array $import) use (&$members): string {
            if ($import[1] !== '') {
                return '';
            }

            foreach (explode(',', str_replace(['{', '}'], '', $import[2])) as $binding) {
                $binding = trim($binding);

                if ($binding !== '' && ! str_starts_with($binding, 'type ')) {
                    $members[] = str_replace(' as ', ': ', $binding);
                }
            }

            return '';
        }, $source);

        $members = array_unique($members);
        sort($members);

        $declaration = 'const { '.implode(', ', $members)." } = window.Admin;\n";

        // After the remaining imports, such as vue, or straight after the script tag when there are none.
        if (preg_match_all("/^import .*;\n/m", $source, $imports, PREG_OFFSET_CAPTURE) > 0) {
            $last = $imports[0][count($imports[0]) - 1];

            return substr_replace($source, $declaration, $last[1] + strlen($last[0]), 0);
        }

        return str_replace('<script setup lang="ts">'."\n", '<script setup lang="ts">'."\n".$declaration, $source);
    }

    private function showFieldBuildSteps(): void
    {
        $this->warnAboutListedEntry();

        $this->components->info('Edit the component, then build it. The admin loads the result automatically.');
        $this->components->bulletList([
            'Install the build tools once: npm install --save-dev vite @vitejs/plugin-vue vue',
            'Build after each change: npx vite build --config resources/admin/vite.config.js',
            'Or rebuild on every save: npx vite build --watch --config resources/admin/vite.config.js',
            'Delete a published file and build again to go back to the package\'s version.',
        ]);
    }

    /**
     * @return array<string, array{type: string, source: string, target: string, description: string}>
     */
    private function items(Filesystem $files): array
    {
        $items = [
            'config' => ['type' => 'file', 'source' => __DIR__.'/../../config/admin.php', 'target' => config_path('admin.php'), 'description' => 'Package settings'],
        ];

        foreach ($files->allFiles(__DIR__.'/../../resources/views') as $view) {
            $relativePath = $view->getRelativePathname();
            $name = 'views/'.Str::before($relativePath, '.blade.php');

            $items[$name] = [
                'type' => 'file',
                'source' => $view->getPathname(),
                'target' => resource_path("views/vendor/admin/{$relativePath}"),
                'description' => $this->viewDescription($view->getContents()),
            ];
        }

        foreach ($files->files(__DIR__.'/../../lang/en') as $language) {
            $items['lang/'.$language->getFilenameWithoutExtension()] = [
                'type' => 'file',
                'source' => $language->getPathname(),
                'target' => lang_path("vendor/admin/en/{$language->getFilename()}"),
                'description' => self::LANGUAGE_DESCRIPTIONS[$language->getFilenameWithoutExtension()] ?? 'Language file',
            ];
        }

        foreach ($files->glob(__DIR__.'/../../resources/js/fields/*Field.vue') as $field) {
            $component = basename($field, '.vue');

            if (in_array($component, self::UNPUBLISHABLE_FIELDS, true)) {
                continue;
            }

            $name = 'fields/'.Str::kebab(Str::beforeLast($component, 'Field'));

            $items[$name] = [
                'type' => 'field',
                'source' => $field,
                'target' => resource_path("admin/fields/{$component}.vue"),
                'description' => 'The '.Str::lower(Str::headline(Str::beforeLast($component, 'Field'))).' field',
            ];
        }

        foreach ($files->glob(__DIR__.'/../../resources/js/parts/*Part.vue') as $part) {
            $component = basename($part, '.vue');

            $items['parts/'.Str::kebab(Str::beforeLast($component, 'Part'))] = [
                'type' => 'part',
                'source' => $part,
                'target' => resource_path("admin/parts/{$component}.vue"),
                'description' => $this->viewDescription((string) file_get_contents($part)),
            ];
        }

        foreach ($files->glob(__DIR__.'/../../resources/js/widgets/*Widget.vue') as $widget) {
            $component = basename($widget, '.vue');

            $items['widgets/'.Str::kebab(Str::beforeLast($component, 'Widget'))] = [
                'type' => 'widget',
                'source' => $widget,
                'target' => resource_path("admin/widgets/{$component}.vue"),
                'description' => $this->viewDescription((string) file_get_contents($widget)),
            ];
        }

        ksort($items);

        return $items;
    }

    /**
     * A view or part describes itself in the Blade or HTML comment it starts with.
     */
    private function viewDescription(string $contents): string
    {
        if (preg_match('/\A(?:\{\{--|<!--)\s*(.+?)\s*(?:--\}\}|-->)/s', $contents, $matches) !== 1) {
            return '';
        }

        return rtrim(Str::before($matches[1], '. '), '.');
    }

    private function relativePath(string $path): string
    {
        return Str::after($path, $this->laravel->basePath().'/');
    }
}
