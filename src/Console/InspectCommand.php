<?php

namespace WebtopUs\Admin\Console;

use Illuminate\Console\Command;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Diagnostics\Inspector;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Describe the admin as this application set it up: resources, fields, features and the dashboard.
 */
class InspectCommand extends Command
{
    /** @var string */
    protected $signature = 'admin:inspect
                            {resource? : A resource to describe in full, by URI key or class name}
                            {--json : Print everything as JSON}';

    /** @var string */
    protected $description = 'Describe the registered resources, their fields and features, and the dashboard';

    public function handle(Inspector $inspector, Admin $admin): int
    {
        $name = $this->argument('resource');

        if (is_string($name) && $name !== '') {
            $resource = $this->findResource($admin, $name);

            if ($resource === null) {
                $this->components->error("No registered resource is called [{$name}]. Run php artisan admin:inspect to list them.");

                return self::FAILURE;
            }

            $description = $inspector->describeResource($resource);

            if ($this->option('json')) {
                $this->printJson($description);
            } else {
                $this->showResource($description);
            }

            return self::SUCCESS;
        }

        $description = $inspector->describe();

        if ($this->option('json')) {
            $this->printJson($description);
        } else {
            $this->showSummary($description);
        }

        return self::SUCCESS;
    }

    private function findResource(Admin $admin, string $name): ?AdminResource
    {
        foreach ($admin->registeredResources() as $resource) {
            if (in_array($name, [$resource::uriKey(), $resource::class, class_basename($resource)], true)) {
                return $resource;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $description
     */
    private function printJson(array $description): void
    {
        $this->line((string) json_encode($description, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $description
     */
    private function showSummary(array $description): void
    {
        /** @var array{version: ?string} $package */
        $package = $description['package'];
        /** @var array<string, mixed> $config */
        $config = $description['config'];
        /** @var list<array<string, mixed>> $resources */
        $resources = $description['resources'];
        /** @var array{class: string, widgets?: list<array<string, mixed>>, error?: string} $dashboard */
        $dashboard = $description['dashboard'];

        $this->components->twoColumnDetail('<fg=green;options=bold>webtop-us/admin</>', (string) ($package['version'] ?? ''));
        $this->components->twoColumnDetail('Path', '/'.ltrim((string) $config['path'], '/'));

        foreach (['roles', 'users', 'registration', 'turnstile', 'two_factor', 'impersonation', 'logs', 'backups', 'system_info'] as $setting) {
            $this->components->twoColumnDetail(ucfirst(str_replace('_', ' ', $setting)), $config[$setting] ? 'on' : 'off');
        }

        $this->newLine();
        $this->table(['Resource', 'Model', 'Policy', 'Fields', 'Features'], array_map(fn (array $resource): array => [
            $resource['uri_key'],
            class_basename((string) $resource['model']),
            $resource['policy'] === null ? ($resource['built_in'] ? 'built in' : '<fg=red>none</>') : class_basename((string) $resource['policy']),
            isset($resource['error']) ? '<fg=red>error</>' : (string) count((array) $resource['fields']),
            isset($resource['error']) ? (string) $resource['error'] : $this->features($resource),
        ], $resources));

        $widgets = isset($dashboard['error']) ? '<fg=red>'.$dashboard['error'].'</>' : count($dashboard['widgets'] ?? []).' widget(s)';
        $this->components->twoColumnDetail('Dashboard <fg=gray>'.$dashboard['class'].'</>', $widgets);
        $this->newLine();
        $this->line('  <fg=gray>php artisan admin:inspect {resource} for its fields, --json for everything, admin:doctor to find problems.</>');
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function features(array $resource): string
    {
        /** @var array<string, mixed> $features */
        $features = $resource['features'];
        $on = array_keys(array_filter($features, fn (mixed $value): bool => $value !== false && $value !== null));

        $counts = array_filter([
            'filters' => count((array) $resource['filters']),
            'actions' => count((array) $resource['actions']),
            'bulk actions' => count((array) $resource['bulk_actions']),
        ]);

        return implode(', ', [
            ...array_map(fn (string $feature): string => str_replace('_', ' ', $feature), $on),
            ...array_map(fn (string $kind, int $count): string => "{$count} {$kind}", array_keys($counts), $counts),
        ]);
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function showResource(array $resource): void
    {
        $this->components->twoColumnDetail('<fg=green;options=bold>'.$resource['class'].'</>', (string) $resource['uri_key']);
        $this->components->twoColumnDetail('Model', (string) $resource['model']);
        $this->components->twoColumnDetail('Policy', (string) ($resource['policy'] ?? ($resource['built_in'] ? 'built in' : '<fg=red>none, so every admin is refused</>')));

        if (isset($resource['error'])) {
            $this->newLine();
            $this->components->error((string) $resource['error']);

            return;
        }

        $this->components->twoColumnDetail('Table', (string) $resource['table']);
        $this->components->twoColumnDetail('Features', $this->features($resource) ?: 'none');

        if ($resource['views'] !== []) {
            $this->components->twoColumnDetail('Own views', implode(', ', array_map(
                fn (string $screen, string $path): string => "{$screen}: {$path}",
                array_keys((array) $resource['views']),
                (array) $resource['views'],
            )));
        }

        foreach (['denied_actions' => 'Denied actions', 'searchable' => 'Searched by', 'sortable' => 'Sortable by'] as $key => $label) {
            $this->components->twoColumnDetail($label, implode(', ', (array) $resource[$key]) ?: 'none');
        }

        $this->newLine();
        $this->table(['Attribute', 'Type', 'Shown on', 'Rules', 'Notes'], array_map(fn (array $field): array => [
            $field['attribute'],
            $field['type'],
            implode(', ', (array) $field['shown_on']),
            implode('|', array_unique([...(array) $field['rules']['create'], ...(array) $field['rules']['update']])),
            implode(', ', array_keys(array_filter([
                'sortable' => $field['sortable'],
                'searchable' => $field['searchable'],
                'readonly' => $field['readonly'],
                'translatable' => $field['translatable'],
                'inline' => $field['inline_editable'],
                'conditional' => $field['show_when'] !== null,
                'dependent' => $field['depends_on'] !== [],
                'tab '.$field['tab'] => $field['tab'] !== null,
                'related '.$field['related_resource'] => $field['related_resource'] !== null,
            ]))),
        ], (array) $resource['fields']));

        foreach (['filters' => 'Filters', 'actions' => 'Actions', 'bulk_actions' => 'Bulk actions'] as $key => $label) {
            $items = (array) $resource[$key];

            if ($items !== []) {
                $this->components->twoColumnDetail($label, implode(', ', array_map(fn (array $item): string => (string) $item['key'], $items)));
            }
        }
    }
}
