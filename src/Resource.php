<?php

namespace WebtopUs\Admin;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Actions\BulkAction;
use WebtopUs\Admin\Actions\Duplicate;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Exports\Export;
use WebtopUs\Admin\Fields\Condition;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\LayoutElement;
use WebtopUs\Admin\Fields\Tab;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\Ordering\Tree;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Screens\Screen;
use WebtopUs\Admin\Screens\ScreenView;
use WebtopUs\Admin\Search\GlobalSearch;
use WebtopUs\Admin\Support\FieldConditions;
use WebtopUs\Admin\Support\FieldDependencies;
use WebtopUs\Admin\Support\FormLayout;
use WebtopUs\Admin\Support\Trash;

abstract class Resource
{
    /**
     * Get the Eloquent model managed by this resource.
     *
     * @return class-string<Model>
     */
    abstract public static function model(): string;

    /**
     * Get the fields shown for this resource, optionally grouped in tabs, sections and columns.
     *
     * @return array<int, Field|Tab|LayoutElement>
     */
    abstract public function fields(): array;

    /**
     * Get every field in order, with tabs and layout elements expanded and each field told its tab.
     *
     * Read fields through this method, never fields(), so fields inside tabs and
     * sections are validated, written and searched like any other.
     *
     * @return array<int, Field>
     *
     * @throws LogicException When two tabs share a key, or an attribute is listed twice.
     */
    public function flatFields(): array
    {
        $fields = [];
        $tabKeys = [];

        $items = $this->fields();

        foreach ($items as $item) {
            if ($item instanceof Tab) {
                if (in_array($item->keyName(), $tabKeys, true)) {
                    throw new LogicException(static::class." has two tabs with the key [{$item->keyName()}].");
                }

                $tabKeys[] = $item->keyName();
            }
        }

        FormLayout::eachField($items, function (Field $field, ?string $tabKey, ?Condition $condition) use (&$fields): void {
            $fields[] = $field->inTab($tabKey)->inLayout($condition)->forResource($this);
        });

        $attributes = array_merge(...array_map(fn (Field $field): array => $field->writtenAttributes(), $fields));

        foreach (array_count_values($attributes) as $attribute => $count) {
            if ($count > 1) {
                throw new LogicException(static::class." lists the [{$attribute}] field more than once.");
            }
        }

        FieldConditions::check($fields, static::class);
        FieldConditions::checkElements(FormLayout::elements($items), $fields, static::class);
        FieldDependencies::check($fields, static::class);

        return $fields;
    }

    /**
     * Get the attributes of the fields hidden for a stored record by their `showWhen()` conditions.
     *
     * @return list<string>
     */
    public function hiddenAttributesFor(Model $record): array
    {
        return FieldConditions::hiddenAttributes($this->flatFields(), fn (Field $field): mixed => $field->resolve($record));
    }

    /**
     * Get the attributes of the fields hidden by their conditions on a submitted form.
     *
     * @param  array<array-key, mixed>  $input
     * @return list<string>
     */
    public function hiddenAttributesForInput(FieldContext $context, array $input, ?Model $record): array
    {
        return FieldConditions::hiddenAttributes($this->flatFields(), $this->formValueResolver($context, $input, $record));
    }

    /**
     * Run the `dependsOn()` callbacks of the given fields with a form's values, changing those field objects.
     *
     * @param  array<int, Field>  $fields  Fields of this resource, which the callbacks change in place.
     * @param  array<array-key, mixed>  $input
     */
    public function applyDependencies(array $fields, FieldContext $context, array $input, ?Model $record): void
    {
        FieldDependencies::apply($fields, $this->flatFields(), $this->formValueResolver($context, $input, $record));
    }

    /**
     * Read a field's value as a submitted form holds it.
     *
     * A field writable in the context is read from the input. Other fields, such
     * as read-only ones, keep the stored value, or the starting value of a new
     * record, as the form shows them.
     *
     * @param  array<array-key, mixed>  $input
     * @return Closure(Field): mixed
     */
    private function formValueResolver(FieldContext $context, array $input, ?Model $record): Closure
    {
        return function (Field $field) use ($context, $input, $record): mixed {
            if ($field->isWritableOn($context) && array_key_exists($field->attribute, $input)) {
                return $input[$field->attribute];
            }

            return $record !== null ? $field->resolve($record) : $field->startingValue();
        };
    }

    /**
     * Get the tabs, in order. Fields outside every tab are shown in a first, general tab.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function tabs(): array
    {
        return array_values(array_map(
            fn (Tab $tab): array => $tab->toDefinition(),
            array_filter($this->fields(), fn (Field|Tab|LayoutElement $item): bool => $item instanceof Tab),
        ));
    }

    /**
     * Get the form's layout, as a tree that names fields by attribute.
     *
     * @return list<array<string, mixed>>
     */
    public function layout(): array
    {
        return FormLayout::nodes($this->fields());
    }

    /**
     * Get the list's columns, in order, when they should differ from fields().
     *
     * Columns are display only, so listing an attribute here never makes it
     * writable. Return null to use fields() that are visible on the index.
     *
     * @return array<int, Field>|null
     */
    public function columns(): ?array
    {
        return null;
    }

    /**
     * Get the filters people can apply to the list, in order.
     *
     * @return array<int, Filter>
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * Get the filters the given admin may use. Others are unknown to the request, as if they were not declared.
     *
     * @return array<int, Filter>
     *
     * @throws LogicException When two filters share a key.
     */
    public function filtersFor(?Authenticatable $user): array
    {
        $filters = array_values(array_filter($this->filters(), fn (Filter $filter): bool => $filter->isVisibleTo($user)));
        $keys = array_map(fn (Filter $filter): string => $filter->key, $this->filters());

        foreach (array_count_values($keys) as $key => $count) {
            if ($count > 1) {
                throw new LogicException(static::class." has two filters with the key [{$key}].");
            }
        }

        return $filters;
    }

    /**
     * Limit a query with validated filter values, keyed by filter key.
     *
     * A filter missing from the values uses its default. An empty value leaves it off.
     *
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $submittedKeys  Keys sent in the request, even when their value is empty
     * @return array<string, array{value: mixed, label: string|null}> The active filters, for the list's chips
     */
    public function applyFilters(Builder $query, ?Authenticatable $user, array $values, array $submittedKeys): array
    {
        $active = [];

        foreach ($this->filtersFor($user) as $filter) {
            $value = in_array($filter->key, $submittedKeys, true) ? ($values[$filter->key] ?? null) : $filter->defaultValue();

            if (! $filter->isActive($value)) {
                continue;
            }

            $query->where(fn (Builder $filtered): Builder => $filter->filter($filtered, $value));
            $active[$filter->key] = ['value' => $value, 'label' => $filter->valueLabel($value)];
        }

        return $active;
    }

    /**
     * Get the custom actions people can run, in order: buttons for a record, or standalone buttons for the list.
     *
     * @return array<int, Action>
     */
    public function actions(): array
    {
        return [];
    }

    /**
     * Get the actions the given admin may see. Others are unknown to the request, as if they were not declared.
     *
     * @return array<int, Action>
     *
     * @throws LogicException When two actions share a key.
     */
    public function actionsFor(?Authenticatable $user): array
    {
        $actions = $this->actions();
        $keys = array_map(fn (Action $action): string => $action->key, $actions);

        foreach (array_count_values($keys) as $key => $count) {
            if ($count > 1) {
                throw new LogicException(static::class." has two actions with the key [{$key}].");
            }
        }

        return array_values(array_filter($actions, fn (Action $action): bool => $action->isAvailableTo($user)));
    }

    /**
     * Get the record actions offered for one record: not standalone, visible for it, and allowed by the policy.
     *
     * @return array<int, Action>
     */
    public function recordActionsFor(?Authenticatable $user, Model $record): array
    {
        return array_values(array_filter(
            $this->actionsFor($user),
            fn (Action $action): bool => ! $action->isStandalone()
                && $action->isVisibleFor($record)
                && $this->allows($action->requiredAbility(), $record),
        ));
    }

    /**
     * Get the standalone actions offered on the list. They need the viewAny ability.
     *
     * @return array<int, Action>
     */
    public function standaloneActionsFor(?Authenticatable $user): array
    {
        if (! $this->permits('viewAny')) {
            return [];
        }

        return array_values(array_filter($this->actionsFor($user), fn (Action $action): bool => $action->isStandalone()));
    }

    /**
     * Get the actions that run on the rows selected on a list page.
     *
     * None by default, so lists have no row checkboxes. Return BulkAction::delete()
     * and your own BulkAction::make() actions to turn selection on.
     *
     * @return array<int, BulkAction>
     */
    public function bulkActions(): array
    {
        return [];
    }

    /**
     * Get the bulk actions the given admin may see on the list.
     *
     * They need the viewAny ability, like the list, and an ability denied for the
     * whole resource removes them. Each selected record is checked when one runs.
     *
     * @return array<int, BulkAction>
     *
     * @throws LogicException When two bulk actions share a key.
     */
    public function bulkActionsFor(?Authenticatable $user): array
    {
        $actions = $this->bulkActions();
        $keys = array_map(fn (BulkAction $action): string => $action->key, $actions);

        foreach (array_count_values($keys) as $key => $count) {
            if ($count > 1) {
                throw new LogicException(static::class." has two bulk actions with the key [{$key}].");
            }
        }

        if (! $this->permits('viewAny')) {
            return [];
        }

        return array_values(array_filter(
            $actions,
            fn (BulkAction $action): bool => $action->isAvailableTo($user) && ! in_array($action->requiredAbility(), $this->deniedActions(), true),
        ));
    }

    /**
     * Put this resource in the topbar's search across every resource.
     *
     * None by default. Return GlobalSearch::make() to search this resource's
     * searchable fields from the topbar, as its list's search does.
     */
    public function globalSearch(): ?GlobalSearch
    {
        return null;
    }

    /**
     * Get the global search the given admin may use: one is declared, a field is searchable, and the list is allowed.
     */
    public function globalSearchFor(?Authenticatable $user): ?GlobalSearch
    {
        $search = $this->globalSearch();

        if ($search === null || $user === null || $this->searchableAttributes() === []) {
            return null;
        }

        return $this->permits('viewAny') ? $search : null;
    }

    /**
     * Turn on the audit log for this resource's records, and set what it records.
     *
     * None by default. Return Audit::make() to record who created, edited,
     * deleted or ran an action on each record through the admin, and show
     * the history on the record's page.
     */
    public function audit(): ?Audit
    {
        return null;
    }

    /**
     * Whether the given admin may read the record's history.
     */
    public function auditVisibleTo(?Authenticatable $user, Model $record): bool
    {
        return $this->audit()?->isVisibleTo($user, $this, $record) ?? false;
    }

    /**
     * Turn on the Duplicate button for records, and set how a copy is made.
     *
     * None by default. Return Duplicate::make() to open the create form filled
     * with a record's values, or add handle() to make the copy with your own code.
     */
    public function duplicate(): ?Duplicate
    {
        return null;
    }

    /**
     * Get the duplication the given admin may run, or null. It needs the create ability, and view on the record when one is given.
     */
    public function duplicateFor(?Authenticatable $user, ?Model $record = null): ?Duplicate
    {
        $duplicate = $this->duplicate();

        if ($duplicate === null || ! $duplicate->isAvailableTo($user) || ! $this->allows(RecordAction::Create)) {
            return null;
        }

        return $record === null || $this->allows(RecordAction::View, $record) ? $duplicate : null;
    }

    /**
     * Turn on the list's Export button, and set its columns and formats.
     *
     * None by default. Return Export::make(), with columns() naming the fields
     * to export, or without it for the list's columns.
     */
    public function export(): ?Export
    {
        return null;
    }

    /**
     * Get the export the given admin may run, or null. It needs the viewAny ability, like the list.
     */
    public function exportFor(?Authenticatable $user): ?Export
    {
        $export = $this->export();

        if ($export === null || ! $export->isAvailableTo($user) || $export->availableFormats() === []) {
            return null;
        }

        return $this->permits('viewAny') ? $export : null;
    }

    /**
     * Let admins put records in order by dragging them on the list, and keep that order.
     *
     * None by default. Return Reorder::make('position') to order records by a
     * whole number column. Lists, relationship options and global search then
     * show records in that order unless sorted otherwise, and new records go last.
     */
    public function reorder(): ?Reorder
    {
        return null;
    }

    /**
     * Get the ordering the given admin may change by dragging, or null. It needs the viewAny ability, like the list.
     */
    public function reorderFor(?Authenticatable $user): ?Reorder
    {
        $reorder = $this->reorder();

        if ($reorder === null || ! $reorder->isAvailableTo($user)) {
            return null;
        }

        return $this->permits('viewAny') ? $reorder : null;
    }

    /**
     * The records as a tree, when reorder() is nested(), or null.
     */
    public function tree(): ?Tree
    {
        $reorder = $this->reorder();

        return $reorder !== null && $reorder->isNested() ? new Tree($this, $reorder) : null;
    }

    /**
     * Give a record a form is saving its place in the order: last among its siblings when it is new,
     * or when a nested record changed parent.
     *
     * @throws ValidationException When a nested record's parent would make a loop or nest too deep.
     */
    public function placeInOrder(Model $record): void
    {
        $tree = $this->tree();

        if ($tree !== null) {
            $tree->place($record);

            return;
        }

        $this->reorder()?->placeNewRecord($this->query(), $record);
    }

    /**
     * Prepare a record for deletion. A nested record's children move up to its parent, so they are kept.
     */
    public function beforeRecordDeleted(Model $record): void
    {
        $this->tree()?->releaseChildren($record);
    }

    /**
     * Whether the admin shows soft deleted records, and offers to restore them and delete them for good.
     *
     * True when the model uses Laravel's SoftDeletes trait. Deleted records are
     * hidden from the list, and its Recycle bin button lists them. Return false
     * to keep them out of the admin, while deletes stay soft.
     */
    public function softDeletes(): bool
    {
        return Trash::isUsedBy(static::model());
    }

    /**
     * Whether soft delete features are on: softDeletes() allows them, and the model keeps deleted records.
     *
     * Never override this. Change softDeletes() instead.
     */
    public function showsTrashedRecords(): bool
    {
        return $this->softDeletes() && Trash::isUsedBy(static::model());
    }

    /**
     * Let each field clean up after a deleted record, such as removing its files.
     *
     * A soft deleted record is still in its table and may be restored, so it keeps
     * them until it is deleted for good.
     */
    public function afterRecordDeleted(Model $record): void
    {
        if (Trash::isRestorable($record)) {
            return;
        }

        foreach ($this->flatFields() as $field) {
            $field->afterDelete($record);
        }
    }

    /**
     * Whether the admin may restore a soft deleted record, or delete one for good.
     */
    public function allowsTrashAction(RecordAction $action, Model $record): bool
    {
        return $this->showsTrashedRecords() && Trash::isTrashed($record) && $this->allows($action, $record);
    }

    /**
     * Get the actions switched off for this resource, for every user.
     *
     * Denying only removes access. An action that is not denied still needs
     * its policy to allow it.
     *
     * @return array<int, RecordAction>
     */
    public function deniedActions(): array
    {
        return [];
    }

    /**
     * Determine whether the current user may perform an action.
     */
    public function allows(RecordAction $action, ?Model $record = null): bool
    {
        return ! in_array($action, $this->deniedActions(), true)
            && $this->permits($action->value, $record);
    }

    /**
     * Refuse the request unless the current user may perform the action.
     *
     * @throws AuthorizationException
     */
    public function authorize(RecordAction $action, ?Model $record = null): void
    {
        if (in_array($action, $this->deniedActions(), true)) {
            throw new AuthorizationException;
        }

        $this->authorizeAbility($action->value, $record);
    }

    /**
     * Whether the user, the current one by default, has a policy ability on this resource, such as viewAny.
     *
     * Every access check goes through here. While admin.roles is on, the user's
     * roles must grant the ability first. A model with a policy then still needs
     * the policy to allow it, so record rules keep working. A model without one
     * is allowed by the role alone. While it is off, only the policy decides.
     */
    public function permits(string $ability, ?Model $record = null, ?Authenticatable $user = null): bool
    {
        $user ??= Auth::user();

        if (Roles::isEnabled()) {
            $permission = Roles::permissionFor($this, $ability);

            if ($permission === null || ! Roles::grants($user, $permission)) {
                return false;
            }

            if (Gate::getPolicyFor(static::model()) === null) {
                return true;
            }
        }

        return Gate::forUser($user)->allows($ability, $record ?? static::model());
    }

    /**
     * Refuse the request unless the current user has the ability, as permits() decides.
     *
     * When the policy is what refuses, its own message is kept.
     *
     * @throws AuthorizationException
     */
    public function authorizeAbility(string $ability, ?Model $record = null): void
    {
        if ($this->permits($ability, $record)) {
            return;
        }

        if (Gate::getPolicyFor(static::model()) !== null) {
            Gate::authorize($ability, $record ?? static::model());
        }

        throw new AuthorizationException;
    }

    /**
     * Get the key that identifies this resource in URLs.
     */
    public static function uriKey(): string
    {
        return Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->plural()
            ->kebab()
            ->toString();
    }

    public function label(): string
    {
        return Str::headline(Str::of(class_basename(static::class))->beforeLast('Resource')->plural()->toString());
    }

    public function singularLabel(): string
    {
        return Str::headline(Str::of(class_basename(static::class))->beforeLast('Resource')->toString());
    }

    /**
     * Get the sidebar icon, from the names listed in resources/js/lib/icons.ts.
     */
    public function icon(): string
    {
        return 'layout-grid';
    }

    /**
     * Get the key of the sidebar group this resource is listed in, or null to list it outside every group.
     *
     * Declare the group's name, icon and place with Admin::navigationGroups(). A key nobody declared still
     * makes a group, named after the key, after the declared ones.
     */
    public function group(): ?string
    {
        return null;
    }

    /**
     * Get this resource's place in the sidebar, among the resources of its group or those outside every group.
     * Lower numbers come first, and equal ones keep the order resources were registered in.
     */
    public function navigationOrder(): int
    {
        return 0;
    }

    /**
     * Replace this resource's screens with views of your own, keyed by screen: index, create, show, edit or history.
     *
     * A path ending in .vue is a component in resources/admin/views, such as orders/Show.vue.
     * Any other is a Blade view, such as admin.orders.show. A view can hold anything, and the
     * screen's own permission still applies. Screens left out keep the admin's version.
     *
     * @return array<string, string>
     */
    public function views(): array
    {
        return [];
    }

    /**
     * Get the views from views(), checked and keyed by screen.
     *
     * @return array<string, ScreenView>
     *
     * @throws InvalidArgumentException When a key is not a screen, or a path names no view.
     */
    public function screenViews(): array
    {
        $views = [];

        foreach ($this->views() as $screen => $path) {
            if (Screen::tryFrom($screen) === null) {
                throw new InvalidArgumentException(static::class."::views() has no screen [{$screen}]. Use ".implode(', ', array_column(Screen::cases(), 'value')).'.');
            }

            $views[$screen] = ScreenView::from($path);
        }

        return $views;
    }

    /**
     * Get the text that identifies a record to people.
     */
    public function title(Model $record): string
    {
        return (string) $record->getKey();
    }

    /**
     * Get the number of records a list shows per page when no size is chosen.
     */
    public function perPage(): int
    {
        $size = config('admin.pagination.per_page', 25);

        return is_numeric($size) ? (int) $size : 0;
    }

    /**
     * Get the page sizes people can choose below the list.
     *
     * @return array<int, int>
     */
    public function perPageOptions(): array
    {
        $options = config('admin.pagination.per_page_options', []);

        return is_array($options) ? array_values($options) : [];
    }

    /**
     * Get the page sizes a list may request: the options and the default size, in order.
     *
     * Never override this. Change perPage() or perPageOptions() instead.
     *
     * @return non-empty-list<int>
     *
     * @throws LogicException when a size is not a whole number of 1 or more.
     */
    public function pageSizes(): array
    {
        $sizes = [self::pageSize($this->perPage(), 'perPage()')];

        foreach ($this->perPageOptions() as $size) {
            $sizes[] = self::pageSize($size, 'perPageOptions()');
        }

        $sizes = array_values(array_unique($sizes));
        sort($sizes);

        return $sizes;
    }

    /**
     * @throws LogicException when the size is not a whole number of 1 or more.
     */
    private static function pageSize(mixed $size, string $method): int
    {
        $isWholeNumber = is_int($size) || (is_string($size) && ctype_digit($size));

        if (! $isWholeNumber || (int) $size < 1) {
            throw new LogicException(static::class."::{$method} must give whole numbers of 1 or more. The defaults come from admin.pagination.");
        }

        return (int) $size;
    }

    /**
     * Get the base query for every read and write.
     *
     * Override this to scope records, for example to the current tenant,
     * or to eager load relationships.
     *
     * @return Builder<Model>
     */
    public function query(): Builder
    {
        return static::newModel()->newQuery();
    }

    public static function newModel(): Model
    {
        $model = static::model();

        return new $model;
    }

    /**
     * Get the fields visible in the given context.
     *
     * @return array<int, Field>
     */
    public function fieldsFor(FieldContext $context): array
    {
        if ($context === FieldContext::Index && ($columns = $this->columns()) !== null) {
            return $columns;
        }

        return array_values(array_filter(
            $this->flatFields(),
            fn (Field $field): bool => $field->isVisibleOn($context),
        ));
    }

    /**
     * Get the fields whose values may be written in the given context.
     *
     * @return array<int, Field>
     */
    public function writableFieldsFor(FieldContext $context): array
    {
        return array_values(array_filter(
            $this->flatFields(),
            fn (Field $field): bool => $field->isWritableOn($context),
        ));
    }

    /**
     * Get the relationships the fields in the given context read, ready for `with()`.
     *
     * A field with a relationship constraint is keyed by its relationship name.
     *
     * @return array<int|string, string|Closure>
     */
    public function relationshipsFor(FieldContext $context): array
    {
        return $this->relationshipsOf([...$this->fieldsFor($context), ...$this->conditionSourcesFor($context)]);
    }

    /**
     * Get the fields that the conditions of the fields in a context read, which hidden values on lists and pages need.
     *
     * @return array<int, Field>
     */
    private function conditionSourcesFor(FieldContext $context): array
    {
        $byAttribute = [];

        foreach ($this->flatFields() as $field) {
            $byAttribute[$field->attribute] = $field;
        }

        $attributes = [];

        foreach ($this->fieldsFor($context) as $field) {
            $attributes = [...$attributes, ...($byAttribute[$field->attribute] ?? null)?->visibilityCondition()?->attributes() ?? []];
        }

        return array_values(array_intersect_key($byAttribute, array_flip($attributes)));
    }

    /**
     * Get the relationships the given fields read, ready for `with()`.
     *
     * @param  array<int, Field>  $fields
     * @return array<int|string, string|Closure>
     */
    public function relationshipsOf(array $fields): array
    {
        $relationships = [];

        foreach ($fields as $field) {
            $relationship = $field->relationship();

            if ($relationship === null) {
                continue;
            }

            $constraint = $field->relationshipConstraint();

            if ($constraint !== null) {
                $relationships[$relationship] = $constraint;
            } elseif (! in_array($relationship, $relationships, true) && ! array_key_exists($relationship, $relationships)) {
                $relationships[] = $relationship;
            }
        }

        return $relationships;
    }

    /**
     * Get the attributes that may be sorted on.
     *
     * @return array<int, string>
     */
    public function sortableAttributes(): array
    {
        return array_values(array_map(
            fn (Field $field): string => $field->attribute,
            array_filter(
                $this->fieldsFor(FieldContext::Index),
                fn (Field $field): bool => $field->isSortable(),
            ),
        ));
    }

    /**
     * Find a field by its attribute.
     */
    public function field(string $attribute): ?Field
    {
        foreach ($this->flatFields() as $field) {
            if ($field->attribute === $attribute) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Get the field that writes an inline edit of a list column, or null when the column is not inline editable.
     *
     * The column only marks the cell. The value is validated and written
     * through the field in fields() with the same attribute, so a column
     * never makes an attribute writable.
     *
     * @throws LogicException When an inline-editable column has no field that can write it on the edit form.
     */
    public function inlineEditField(string $attribute): ?Field
    {
        $column = collect($this->fieldsFor(FieldContext::Index))->first(
            fn (Field $field): bool => $field->attribute === $attribute,
        );

        if ($column === null || ! $column->isInlineEditable()) {
            return null;
        }

        $field = $this->field($attribute);

        if ($field === null || ! $field->isWritableOn(FieldContext::Update) || ! $field->supportsInlineEditing()) {
            throw new LogicException(static::class." marks the [{$attribute}] column inline editable, but no field in fields() can write it on the edit form.");
        }

        foreach ($this->flatFields() as $candidate) {
            if (in_array($attribute, $candidate->visibilityCondition()?->attributes() ?? [], true)) {
                throw new LogicException(static::class." marks the [{$attribute}] column inline editable, but [{$candidate->attribute}] shows depending on it, and an inline edit would skip the form's conditions.");
            }

            if (in_array($attribute, $candidate->dependencies(), true)) {
                throw new LogicException(static::class." marks the [{$attribute}] column inline editable, but [{$candidate->attribute}] changes with it through dependsOn(), and an inline edit would skip that.");
            }
        }

        if ($field->dependencies() !== []) {
            throw new LogicException(static::class." marks the [{$attribute}] column inline editable, but the field changes with other fields through dependsOn(), which an inline edit cannot send.");
        }

        return $field;
    }

    /**
     * Get the attributes included in a search.
     *
     * @return array<int, string>
     */
    public function searchableAttributes(): array
    {
        return array_values(array_unique(array_map(
            fn (Field $field): string => $field->attribute,
            array_filter(
                [...$this->flatFields(), ...($this->columns() ?? [])],
                fn (Field $field): bool => $field->isSearchable(),
            ),
        )));
    }

    /**
     * Limit a query to records matching the search term.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function applySearch(Builder $query, string $term): Builder
    {
        $attributes = $this->searchableAttributes();

        if ($attributes === []) {
            return $query;
        }

        $fieldsByAttribute = [];

        foreach ([...$this->flatFields(), ...($this->columns() ?? [])] as $field) {
            $fieldsByAttribute[$field->attribute] ??= $field;
        }

        return $query->where(function (Builder $searchQuery) use ($attributes, $fieldsByAttribute, $term): void {
            foreach ($attributes as $attribute) {
                foreach (($fieldsByAttribute[$attribute] ?? null)?->searchColumns() ?? [$attribute] as $column) {
                    $searchQuery->orWhereLike($column, "%{$term}%");
                }
            }
        });
    }

    /**
     * Order a query, using the primary key to keep pagination stable.
     *
     * Without an attribute, records are in their reorder() order, or newest first.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function applySort(Builder $query, ?string $attribute, string $direction): Builder
    {
        $keyName = $query->getModel()->getKeyName();

        if ($attribute === null) {
            return $this->reorder()?->apply($query) ?? $query->orderByDesc($keyName);
        }

        $sortDirection = $direction === 'desc' ? 'desc' : 'asc';
        $sortField = collect($this->fieldsFor(FieldContext::Index))->first(
            fn (Field $field): bool => $field->attribute === $attribute,
        );

        return $query->orderBy($sortField?->sortColumn() ?? $attribute, $sortDirection)->orderBy($keyName, $sortDirection);
    }
}
