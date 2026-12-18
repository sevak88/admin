<?php

namespace WebtopUs\Admin\Diagnostics;

use BackedEnum;
use Closure;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Gate;
use JsonSerializable;
use Stringable;
use Throwable;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Support\SystemInfo;
use WebtopUs\Admin\Support\Turnstile;
use WebtopUs\Admin\Widgets\Widget;

/**
 * Describes the admin as the host set it up, for admin:inspect.
 *
 * It reads declarations only, never records, and needs no logged-in admin.
 * A resource whose declaration throws is listed with the error, so one broken
 * resource never hides the others.
 */
class Inspector
{
    /** Lists longer than this, such as the options of a country field, are counted rather than listed. */
    public const MAX_LIST_ITEMS = 25;

    public function __construct(private readonly Admin $admin) {}

    /**
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'package' => [
                'name' => 'webtop-us/admin',
                'version' => class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('webtop-us/admin')
                    ? InstalledVersions::getPrettyVersion('webtop-us/admin')
                    : null,
            ],
            'config' => $this->config(),
            'resources' => array_map(fn (AdminResource $resource): array => $this->describeResource($resource), $this->admin->registeredResources()),
            'dashboard' => $this->dashboard(),
            'permissions' => $this->admin->declaredPermissions(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function describeResource(AdminResource $resource): array
    {
        $model = $resource::model();
        $policy = Gate::getPolicyFor($model);

        $summary = [
            'class' => $resource::class,
            'uri_key' => $resource::uriKey(),
            'built_in' => Doctor::isBuiltIn($resource),
            'model' => $model,
            'policy' => $policy === null ? null : $policy::class,
        ];

        try {
            return [...$summary, ...$this->resourceDetails($resource)];
        } catch (Throwable $exception) {
            return [...$summary, 'error' => $exception->getMessage()];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resourceDetails(AdminResource $resource): array
    {
        $columns = $resource->columns();
        $reorder = $resource->reorder();

        return [
            'table' => $resource::newModel()->getTable(),
            'label' => $resource->label(),
            'singular_label' => $resource->singularLabel(),
            'icon' => $resource->icon(),
            'per_page' => $resource->perPage(),
            'denied_actions' => array_map(fn (RecordAction $action): string => $action->value, $resource->deniedActions()),
            'searchable' => $resource->searchableAttributes(),
            'sortable' => $resource->sortableAttributes(),
            'fields' => array_map(fn (Field $field): array => $this->describeField($field), $resource->flatFields()),
            'tabs' => $resource->tabs(),
            'layout' => $resource->layout(),
            'views' => $resource->views(),
            'columns' => $columns === null ? null : array_map(fn (Field $column): string => $column->attribute, $columns),
            'filters' => array_map(fn (Filter $filter): array => [
                'key' => $filter->key,
                'label' => $filter->label,
                'class' => $filter::class,
            ], $resource->filters()),
            'actions' => array_map(fn (Action $action): array => [
                'key' => $action->key,
                'label' => $action->label,
                'kind' => match (true) {
                    $action->isLink() => 'link',
                    $action->isStandalone() => 'standalone',
                    default => 'record',
                },
                'ability' => $action->isStandalone() || $action->isLink() ? null : $action->requiredAbility()->value,
            ], $resource->actions()),
            'bulk_actions' => array_map(fn (BulkAction $action): array => [
                'key' => $action->key,
                'label' => $action->label,
                'ability' => $action->requiredAbility()->value,
            ], $resource->bulkActions()),
            'features' => [
                'export' => $resource->export() !== null,
                'duplicate' => $resource->duplicate() !== null,
                'audit' => $resource->audit() !== null,
                'reorder' => $reorder?->column,
                'reorder_parent' => $reorder?->parentColumn(),
                'global_search' => $resource->globalSearch() !== null,
                'soft_deletes' => $resource->showsTrashedRecords(),
            ],
            'permissions' => Roles::isEnabled() ? array_values(array_filter(array_map(
                fn (string $ability): ?string => Roles::permissionFor($resource, $ability),
                ['view', 'create', 'update', 'delete', 'restore', 'forceDelete'],
            ))) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function describeField(Field $field): array
    {
        $definition = $field->toDefinition();

        return [
            'attribute' => $field->attribute,
            'label' => $field->label,
            'type' => class_basename($field),
            'class' => $field::class,
            'component' => $definition['component'],
            'tab' => $definition['tab'],
            'shown_on' => array_keys(array_filter($definition['visibility'])),
            'written_on' => array_values(array_map(
                fn (FieldContext $context): string => $context->value,
                array_filter([FieldContext::Create, FieldContext::Update], fn (FieldContext $context): bool => $field->isWritableOn($context)),
            )),
            'rules' => [
                'create' => $this->rulesOf($field, FieldContext::Create),
                'update' => $this->rulesOf($field, FieldContext::Update),
            ],
            'required' => $definition['required'],
            'sortable' => $definition['sortable'],
            'searchable' => $definition['searchable'],
            'readonly' => $definition['readonly'],
            'translatable' => $definition['translatable'],
            'inline_editable' => $definition['inline_editable'],
            'relationship' => $field->relationship(),
            'related_resource' => $this->relatedUriKey($field),
            'show_when' => $definition['show_when'],
            'depends_on' => $definition['depends_on'],
            'default' => $this->compact($definition['default']),
            'meta' => $this->compact($definition['meta']),
        ];
    }

    private function relatedUriKey(Field $field): ?string
    {
        if (! method_exists($field, 'relatedResource')) {
            return null;
        }

        try {
            $related = $field->relatedResource();
        } catch (Throwable) {
            return null;
        }

        return $related instanceof AdminResource ? $related::uriKey() : null;
    }

    /**
     * The field's rules on a form with no record, or why they cannot be read without one.
     *
     * @return list<string>
     */
    private function rulesOf(Field $field, FieldContext $context): array
    {
        try {
            return $this->describeRules($field->rulesFor($context));
        } catch (Throwable $exception) {
            return ['unreadable without a record: '.$exception->getMessage()];
        }
    }

    /**
     * Rules as text: strings as they are, rule objects by their text or class, closures by name.
     *
     * @param  array<array-key, mixed>  $rules
     * @return list<string>
     */
    private function describeRules(array $rules): array
    {
        return array_values(array_map(fn (mixed $rule): string => match (true) {
            is_string($rule) => $rule,
            $rule instanceof Closure => 'closure',
            $rule instanceof Stringable => (string) $rule,
            is_object($rule) => $rule::class,
            default => get_debug_type($rule),
        }, $rules));
    }

    /**
     * Shorten long lists, and turn objects into something JSON can hold.
     */
    private function compact(mixed $value): mixed
    {
        if (is_array($value)) {
            if (count($value) > self::MAX_LIST_ITEMS) {
                return count($value).' items';
            }

            return array_map(fn (mixed $item): mixed => $this->compact($item), $value);
        }

        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof Closure => 'closure',
            $value instanceof JsonSerializable => $this->compact($value->jsonSerialize()),
            $value instanceof Stringable => (string) $value,
            is_object($value) => $value::class,
            default => $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'path' => config('admin.path'),
            'guard' => config('admin.guard'),
            'user_model' => config('admin.user_model'),
            'resources_path' => config('admin.resources.path'),
            'resources_namespace' => config('admin.resources.namespace'),
            'locales' => array_keys((array) config('admin.locales', [])),
            'content_locales' => array_keys((array) config('admin.content_locales', [])),
            'roles' => Roles::isEnabled(),
            'users' => (bool) config('admin.users.enabled'),
            'registration' => (bool) config('admin.registration.enabled'),
            'turnstile' => Turnstile::isEnabled(),
            'two_factor' => (bool) config('admin.two_factor.enabled'),
            'impersonation' => (bool) config('admin.impersonation.enabled'),
            'logs' => (bool) config('admin.logs.enabled'),
            'backups' => (bool) config('admin.backups.enabled'),
            'system_info' => SystemInfo::isEnabled(),
            'rich_text_editor' => config('admin.rich_text.editor'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboard(): array
    {
        $dashboard = $this->admin->currentDashboard();

        try {
            $widgets = array_map(fn (Widget $widget): array => [
                'key' => $widget->key,
                'label' => $widget->label,
                'class' => $widget::class,
                'width' => $widget->definition()['width'],
            ], $dashboard->widgets());
        } catch (Throwable $exception) {
            return ['class' => $dashboard::class, 'error' => $exception->getMessage()];
        }

        return ['class' => $dashboard::class, 'widgets' => $widgets];
    }
}
