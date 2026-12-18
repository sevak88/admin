<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebtopUs\Admin\Models\AdminUser;

class MakeResourceCommand extends Command
{
    /** Columns that hold secrets are never generated, because a field would expose them. */
    private const SENSITIVE_COLUMN_PATTERN = '/(password|secret|token|api_key|private_key)/i';

    private const SKIPPED_COLUMNS = ['created_at', 'updated_at', 'deleted_at', 'email_verified_at'];

    private const TITLE_COLUMNS = ['title', 'name', 'label', 'email'];

    /** Translatable columns with these words in their name get a textarea. */
    private const LONG_TEXT_PATTERN = '/(body|content|description|excerpt|summary|text)/i';

    /** Short text columns with these names get an Email field. */
    private const EMAIL_COLUMN_PATTERN = '/^(email|.+_email)$/i';

    /** Short text columns with these names get a Url field. */
    private const URL_COLUMN_PATTERN = '/^(url|website|homepage|link|.+_url)$/i';

    /** @var string */
    protected $signature = 'admin:resource
                            {name : The model name, such as Post}
                            {--model= : The full model class, when it is not in App\\Models}
                            {--without-policy : Do not create a policy}
                            {--force : Overwrite an existing resource}';

    /** @var string */
    protected $description = 'Create an admin resource for a model, with fields from its table';

    public function handle(Filesystem $files): int
    {
        $name = Str::of($this->argument('name'))->replaceEnd('Resource', '')->toString();

        if (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $name) !== 1) {
            $this->components->error('Use a plain model name, such as Post.');

            return self::FAILURE;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $this->option('model') ?? $this->laravel->getNamespace().'Models\\'.Str::studly($name);

        if (! class_exists($modelClass)) {
            $this->components->error("The model [{$modelClass}] does not exist.");

            return self::FAILURE;
        }

        $resourceDirectory = config('admin.resources.path') ?? app_path('Admin');
        $resourcePath = rtrim($resourceDirectory, '/').'/'.Str::studly($name).'Resource.php';

        if ($files->exists($resourcePath) && ! $this->option('force')) {
            $this->components->error("The resource [{$resourcePath}] already exists.");

            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($resourcePath));
        $files->put($resourcePath, $this->buildResource($files, new $modelClass, Str::studly($name)));

        $this->components->info("Created [{$resourcePath}].");

        if (! $this->option('without-policy')) {
            $this->createPolicy($files, $modelClass);
        }

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function createPolicy(Filesystem $files, string $modelClass): void
    {
        $model = class_basename($modelClass);
        $policyPath = app_path("Policies/{$model}Policy.php");

        if ($files->exists($policyPath)) {
            $this->components->warn("Kept [{$policyPath}]. Its user parameter must accept AdminUser.");

            return;
        }

        $stub = $files->get(__DIR__.'/../../stubs/Policy.stub');
        $variable = Str::camel($model);

        $files->ensureDirectoryExists(dirname($policyPath));
        $files->put($policyPath, strtr($stub, [
            '{{ namespace }}' => $this->laravel->getNamespace().'Policies',
            '{{ imports }}' => $this->policyImports($modelClass),
            '{{ model }}' => $model,
            '{{ class }}' => "{$model}Policy",
            // The admin is already $user, so a User model would redefine it.
            '{{ variable }}' => $variable === 'user' ? 'record' : $variable,
        ]));

        $this->components->warn("Created [{$policyPath}]. It allows every admin user, so tighten it if needed.");

        if (! str_starts_with(ltrim($modelClass, '\\'), $this->laravel->getNamespace())) {
            $this->components->warn("Laravel only discovers policies for models in the application namespace. Register this one in a service provider's boot() method with Gate::policy({$model}::class, {$model}Policy::class)");
        }
    }

    /**
     * Build the policy's use statements.
     *
     * A model extending AdminUser, such as App\Models\AdminUser, is what the
     * guard returns, so it types the admin parameter too, and the package
     * class is not imported under the same name.
     *
     * @param  class-string<Model>  $modelClass
     */
    private function policyImports(string $modelClass): string
    {
        $imports = is_a($modelClass, AdminUser::class, true)
            ? [ltrim($modelClass, '\\')]
            : [ltrim($modelClass, '\\'), AdminUser::class];

        sort($imports);

        return implode("\n", array_map(fn (string $import): string => "use {$import};", $imports));
    }

    private function buildResource(Filesystem $files, Model $model, string $name): string
    {
        $fields = [];
        $imports = [ltrim($model::class, '\\'), 'WebtopUs\\Admin\\Resource'];
        $columns = $this->columns($model);
        $uniqueColumns = $this->uniqueColumns($model);
        $usesModelType = false;
        $translatableColumns = [];

        $titleColumn = collect(self::TITLE_COLUMNS)->first(
            fn (string $candidate): bool => in_array($candidate, array_column($columns, 'name'), true),
        );

        foreach ($columns as $column) {
            $fieldClass = $this->fieldClassFor($model, $column);

            if ($fieldClass === null) {
                continue;
            }

            $isTranslatable = $this->isTranslatableColumn($model, $column);

            if ($isTranslatable) {
                $fieldClass = preg_match(self::LONG_TEXT_PATTERN, $column['name']) === 1 ? 'Textarea' : 'Text';
                $translatableColumns[] = $column['name'];
            }

            $isUnique = ! $isTranslatable && in_array($column['name'], $uniqueColumns, true);
            // A Slug adds its own unique rule through ->unique(), so it needs no Rule import or closure.
            $usesRuleClosure = $isUnique && $fieldClass !== 'Slug';
            $usesModelType = $usesModelType || $usesRuleClosure;
            $imports[] = "WebtopUs\\Admin\\Fields\\{$fieldClass}";

            if ($usesRuleClosure) {
                $imports[] = 'Illuminate\\Validation\\Rule';
            }

            $fields[] = '            '.$this->fieldCode($fieldClass, $column, $model, $isUnique, $isTranslatable, $titleColumn).',';
        }

        if ($usesModelType || $titleColumn !== null) {
            $imports[] = 'Illuminate\\Database\\Eloquent\\Model';
        }

        $isTitleTranslatable = in_array($titleColumn, $translatableColumns, true);

        if ($isTitleTranslatable) {
            $imports[] = 'WebtopUs\\Admin\\Support\\ContentLocales';
        }

        $this->warnAboutForeignKeys($columns);
        $this->warnAboutTranslatableColumns($translatableColumns);

        $imports = array_values(array_unique($imports));
        sort($imports);

        return strtr($files->get(__DIR__.'/../../stubs/Resource.stub'), [
            '{{ namespace }}' => trim((string) config('admin.resources.namespace'), '\\'),
            '{{ imports }}' => implode("\n", array_map(fn (string $import): string => "use {$import};", $imports)),
            '{{ class }}' => "{$name}Resource",
            '{{ model }}' => class_basename($model),
            '{{ title }}' => $titleColumn === null ? '' : <<<PHP

                public function title(Model \$record): string
                {
                    return {$this->titleCode((string) $titleColumn, $isTitleTranslatable)};
                }

            PHP,
            '{{ fields }}' => $fields === [] ? '            //' : implode("\n", $fields),
        ]);
    }

    /**
     * @return array<int, array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool}>
     */
    private function columns(Model $model): array
    {
        $schema = Schema::connection($model->getConnectionName());

        if (! $schema->hasTable($model->getTable())) {
            $this->components->warn("The table [{$model->getTable()}] does not exist, so no fields were generated.");

            return [];
        }

        return $schema->getColumns($model->getTable());
    }

    /**
     * @return array<int, string>
     */
    private function uniqueColumns(Model $model): array
    {
        $schema = Schema::connection($model->getConnectionName());

        if (! $schema->hasTable($model->getTable())) {
            return [];
        }

        return collect($schema->getIndexes($model->getTable()))
            ->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'] && count($index['columns']) === 1)
            ->map(fn (array $index): string => $index['columns'][0])
            ->values()
            ->all();
    }

    /**
     * @param  array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool}  $column
     */
    private function fieldClassFor(Model $model, array $column): ?string
    {
        $name = $column['name'];

        if (
            $name === $model->getKeyName()
            || in_array($name, self::SKIPPED_COLUMNS, true)
            || in_array($name, $model->getHidden(), true)
            || preg_match(self::SENSITIVE_COLUMN_PATTERN, $name) === 1
            || str_ends_with($name, '_id')
        ) {
            return null;
        }

        $type = strtolower($column['type_name']);

        return match (true) {
            in_array($name, ['color', 'colour'], true) => 'Color',
            $type === 'bool', $type === 'boolean', str_starts_with(strtolower($column['type']), 'tinyint(1)') => 'Boolean',
            str_contains($type, 'text') => 'Textarea',
            str_contains($type, 'int'), in_array($type, ['decimal', 'numeric', 'float', 'double', 'real'], true) => 'Number',
            $type === 'date' => 'Date',
            str_contains($type, 'datetime'), str_contains($type, 'timestamp') => 'DateTime',
            $name === 'slug' => 'Slug',
            preg_match(self::EMAIL_COLUMN_PATTERN, $name) === 1 => 'Email',
            preg_match(self::URL_COLUMN_PATTERN, $name) === 1 => 'Url',
            default => 'Text',
        };
    }

    /**
     * @param  array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool}  $column
     */
    private function fieldCode(string $fieldClass, array $column, Model $model, bool $isUnique, bool $isTranslatable, ?string $titleColumn): string
    {
        $name = $column['name'];
        $label = Str::headline($name);
        $attribute = Str::snake($label) === $name ? '' : ", '{$name}'";
        $isRequired = ! $column['nullable'] && $column['default'] === null && $fieldClass !== 'Boolean';
        $isPlainText = in_array($fieldClass, ['Text', 'Textarea', 'Email', 'Url', 'Slug'], true);
        $isShortText = in_array($fieldClass, ['Text', 'Email', 'Url', 'Slug'], true);

        $rules = [];

        if ($isRequired) {
            $rules[] = "'required'";
        } elseif ($isPlainText) {
            $rules[] = "'nullable'";
        }

        if ($isPlainText) {
            $rules[] = "'string'";
        }

        if ($isShortText) {
            preg_match('/\((\d+)\)/', $column['type'], $length);
            $rules[] = "'max:".($length[1] ?? 255)."'";
        }

        $code = "{$fieldClass}::make('{$label}'{$attribute})";

        if ($isTranslatable) {
            $code .= '->translatable()';
        }

        if ($fieldClass === 'Slug') {
            $code .= $titleColumn !== null ? "->from('{$titleColumn}')" : '';
            $code .= $isUnique ? '->unique()' : '';
            $code .= '->rules(['.implode(', ', $rules).'])';
        } elseif ($isUnique) {
            $rules[] = "Rule::unique('{$model->getTable()}', '{$name}')->ignore(\$record)";
            $code .= '->rules(fn (?Model $record): array => ['.implode(', ', $rules).'])';
        } elseif ($rules !== []) {
            $code .= '->rules(['.implode(', ', $rules).'])';
        }

        if (in_array($fieldClass, ['Text', 'Email', 'Url', 'Slug', 'Number', 'Date', 'DateTime'], true)) {
            $code .= '->sortable()';
        }

        return $isShortText ? "{$code}->searchable()" : $code;
    }

    private function titleCode(string $titleColumn, bool $isTranslatable): string
    {
        return $isTranslatable
            ? "(string) ContentLocales::translate(\$record, '{$titleColumn}')"
            : "(string) \$record->getAttribute('{$titleColumn}')";
    }

    /**
     * A JSON column, an array cast or spatie/laravel-translatable marks a column
     * as translatable. SQLite reports JSON columns as text, so casts count too.
     *
     * @param  array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool}  $column
     */
    private function isTranslatableColumn(Model $model, array $column): bool
    {
        $name = $column['name'];

        if (method_exists($model, 'getTranslatableAttributes') && in_array($name, (array) $model->getTranslatableAttributes(), true)) {
            return true;
        }

        return in_array(strtolower($column['type_name']), ['json', 'jsonb'], true)
            || $model->hasCast($name, ['array', 'json', 'object', AsArrayObject::class, AsCollection::class]);
    }

    /**
     * @param  list<string>  $columns
     */
    private function warnAboutTranslatableColumns(array $columns): void
    {
        foreach ($columns as $column) {
            $this->components->warn("Made [{$column}] translatable, because it holds JSON. Remove ->translatable() if it does not hold one text per language.");
        }
    }

    /**
     * @param  array<int, array{name: string}>  $columns
     */
    private function warnAboutForeignKeys(array $columns): void
    {
        foreach ($columns as $column) {
            if (str_ends_with($column['name'], '_id')) {
                $relationship = Str::camel(Str::beforeLast($column['name'], '_id'));

                $this->components->warn("Skipped [{$column['name']}]. Add it with BelongsTo::make('".Str::headline($relationship)."').");
            }
        }
    }
}
