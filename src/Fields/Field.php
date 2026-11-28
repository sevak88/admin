<?php

namespace Sevak88\Admin\Fields;

use ArrayObject;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Sevak88\Admin\Resource as AdminResource;
use Sevak88\Admin\Support\ContentLocales;
use Stringable;
use UnitEnum;

/**
 * @phpstan-consistent-constructor
 *
 * @phpstan-type FieldRules array<int, mixed>|Closure(?Model): array<int, mixed>
 */
abstract class Field
{
    public readonly string $attribute;

    protected bool $isSortable = false;

    protected bool $isSearchable = false;

    protected bool $isReadonly = false;

    protected bool $isTranslatable = false;

    protected bool $isInlineEditable = false;

    protected ?string $helpText = null;

    protected mixed $defaultValue = null;

    protected ?string $tabKey = null;

    protected ?Condition $visibilityCondition = null;

    protected bool $isClearedWhenHidden = false;

    /** @var list<string> */
    protected array $dependencies = [];

    /** @var list<Closure(static, array<string, mixed>): mixed> */
    protected array $dependencyCallbacks = [];

    /** @var array<int, FieldContext> */
    protected array $hiddenContexts = [];

    /** @var FieldRules */
    protected array|Closure $rules = [];

    /** @var FieldRules */
    protected array|Closure $creationRules = [];

    /** @var FieldRules */
    protected array|Closure $updateRules = [];

    public function __construct(public readonly string $label, ?string $attribute = null)
    {
        $this->attribute = $attribute ?? Str::snake($label);
    }

    /**
     * Create a new field.
     */
    public static function make(string $label, ?string $attribute = null): static
    {
        return new static($label, $attribute);
    }

    /**
     * Get the name of the frontend component that renders this field.
     */
    abstract public function component(): string;

    /**
     * Get extra data the frontend component needs.
     *
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [];
    }

    public function sortable(bool $isSortable = true): static
    {
        $this->isSortable = $isSortable;

        return $this;
    }

    public function searchable(bool $isSearchable = true): static
    {
        $this->isSearchable = $isSearchable;

        return $this;
    }

    public function readonly(bool $isReadonly = true): static
    {
        $this->isReadonly = $isReadonly;

        return $this;
    }

    /**
     * Store one value per content locale, as a JSON map such as {"en": "Hello"}.
     *
     * The attribute needs a JSON column, and an array cast or
     * spatie/laravel-translatable on the model. Only fields that keep the
     * default resolve() and fill() can be translatable.
     *
     * @throws LogicException When this field type transforms its values.
     */
    public function translatable(bool $isTranslatable = true): static
    {
        if ($isTranslatable && ! $this->supportsTranslations()) {
            throw new LogicException(static::class.' fields cannot be translatable.');
        }

        $this->isTranslatable = $isTranslatable;

        return $this;
    }

    /**
     * Let people edit this column's value from the list, in a popover on its cell.
     *
     * It only takes effect on a list column. The edit is validated and written
     * through the field in fields() with the same attribute, which must be
     * writable on the edit form, so marking a column never makes it writable.
     *
     * @throws LogicException When this field type cannot be edited in a cell.
     */
    public function inlineEditable(bool $isInlineEditable = true): static
    {
        if ($isInlineEditable && ! $this->supportsInlineEditing()) {
            throw new LogicException(static::class.' fields cannot be edited inline.');
        }

        $this->isInlineEditable = $isInlineEditable;

        return $this;
    }

    public function help(string $helpText): static
    {
        $this->helpText = $helpText;

        return $this;
    }

    public function hideFromIndex(): static
    {
        return $this->hideOn(FieldContext::Index);
    }

    public function hideFromDetail(): static
    {
        return $this->hideOn(FieldContext::Detail);
    }

    public function hideWhenCreating(): static
    {
        return $this->hideOn(FieldContext::Create);
    }

    public function hideWhenUpdating(): static
    {
        return $this->hideOn(FieldContext::Update);
    }

    /**
     * Show the field only while another field has the given value, or one of a list of values.
     *
     * Pass a Condition to test several fields or other comparisons. Calling it
     * again adds a condition, and every one must pass. A hidden field is not
     * validated or written, so its stored value is kept unless clearWhenHidden()
     * is set. List and detail pages leave out the value for records where it is hidden.
     *
     * @throws InvalidArgumentException When a field name is given without a value.
     */
    public function showWhen(Condition|string $attributeOrCondition, mixed $value = null): static
    {
        if (is_string($attributeOrCondition) && func_num_args() < 2) {
            throw new InvalidArgumentException("showWhen('{$attributeOrCondition}') needs a value to compare with. Use showWhenFilled() to test for any value.");
        }

        return $this->addVisibilityCondition(
            $attributeOrCondition instanceof Condition ? $attributeOrCondition : Condition::equals($attributeOrCondition, $value),
        );
    }

    /**
     * Hide the field while another field has the given value, or one of a list of values.
     *
     * @throws InvalidArgumentException When a field name is given without a value.
     */
    public function hideWhen(Condition|string $attributeOrCondition, mixed $value = null): static
    {
        if (is_string($attributeOrCondition) && func_num_args() < 2) {
            throw new InvalidArgumentException("hideWhen('{$attributeOrCondition}') needs a value to compare with. Use showWhen(Condition::blank('{$attributeOrCondition}')) to test for no value.");
        }

        return $this->addVisibilityCondition(Condition::not(
            $attributeOrCondition instanceof Condition ? $attributeOrCondition : Condition::equals($attributeOrCondition, $value),
        ));
    }

    /**
     * Show the field only while another field has a value.
     */
    public function showWhenFilled(string $attribute): static
    {
        return $this->addVisibilityCondition(Condition::filled($attribute));
    }

    /**
     * Write an empty value when the form is saved while this field is hidden by its condition.
     */
    public function clearWhenHidden(bool $isClearedWhenHidden = true): static
    {
        $this->isClearedWhenHidden = $isClearedWhenHidden;

        return $this;
    }

    /**
     * Change the field while the form is filled in, from the values of other fields.
     *
     * The callback gets this field and the named fields' values, keyed by
     * attribute, and changes the field: its options, help, rules or anything
     * else. The form asks the server again whenever one of those values
     * changes, and saving runs the callback with the submitted values, so the
     * rules it sets are the ones that validate. Values come from the browser,
     * so treat them as untrusted input. A translatable field passes its main
     * language. Calling it again adds a callback, run in order.
     *
     * Lists, detail pages and exports do not run it, so declare every option
     * the field can have in options(), and narrow them here.
     *
     * @param  string|list<string>  $attributes
     * @param  Closure(static, array<string, mixed>): mixed  $callback
     */
    public function dependsOn(string|array $attributes, Closure $callback): static
    {
        $attributes = (array) $attributes;

        if ($attributes === []) {
            throw new InvalidArgumentException("dependsOn() on [{$this->attribute}] needs at least one field name.");
        }

        $this->dependencies = array_values(array_unique([...$this->dependencies, ...$attributes]));
        $this->dependencyCallbacks[] = $callback;

        return $this;
    }

    /**
     * Get the attributes of the fields this field depends on.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return $this->dependencies;
    }

    /**
     * Run the dependsOn() callbacks with the values of the fields they read.
     *
     * @internal
     *
     * @param  array<string, mixed>  $values
     */
    public function applyDependencies(array $values): static
    {
        foreach ($this->dependencyCallbacks as $callback) {
            $callback($this, $values);
        }

        return $this;
    }

    /**
     * Get the condition that decides whether the field shows, or null when it always does.
     */
    public function visibilityCondition(): ?Condition
    {
        return $this->visibilityCondition;
    }

    public function isClearedWhenHidden(): bool
    {
        return $this->isClearedWhenHidden;
    }

    /**
     * Write the empty value of this field, for a field hidden by its condition with clearWhenHidden().
     */
    public function clear(Model $record): void
    {
        $this->fill($record, $this->isTranslatable ? array_fill_keys(ContentLocales::codes(), null) : null);
    }

    /**
     * Get the value a new record starts with, which conditions read on a create form when no value is sent.
     */
    public function startingValue(): mixed
    {
        return $this->defaultValue;
    }

    /**
     * Set the value a new record starts with on the create form.
     */
    public function default(mixed $defaultValue): static
    {
        $this->defaultValue = $defaultValue;

        return $this;
    }

    /**
     * Set the validation rules for creating and updating.
     *
     * @param  FieldRules  $rules
     */
    public function rules(array|Closure $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * Set the validation rules that only apply when creating.
     *
     * @param  FieldRules  $rules
     */
    public function creationRules(array|Closure $rules): static
    {
        $this->creationRules = $rules;

        return $this;
    }

    /**
     * Set the validation rules that only apply when updating.
     *
     * @param  FieldRules  $rules
     */
    public function updateRules(array|Closure $rules): static
    {
        $this->updateRules = $rules;

        return $this;
    }

    /**
     * Record the tab this field is listed in. Resource::flatFields() calls this.
     *
     * @internal
     */
    public function inTab(?string $tabKey): static
    {
        $this->tabKey = $tabKey;

        return $this;
    }

    /**
     * Tell the field which resource lists it. Resource::flatFields() calls this.
     *
     * Fields that need the model, such as Slug for its unique rule, override it.
     *
     * @internal
     */
    public function forResource(AdminResource $resource): static
    {
        return $this;
    }

    public function tabKey(): ?string
    {
        return $this->tabKey;
    }

    public function isSortable(): bool
    {
        return $this->isSortable;
    }

    public function isSearchable(): bool
    {
        return $this->isSearchable;
    }

    public function isTranslatable(): bool
    {
        return $this->isTranslatable;
    }

    public function isInlineEditable(): bool
    {
        return $this->isInlineEditable;
    }

    /**
     * Determine whether this field type can store one value per locale.
     *
     * Override and return false in a field that transforms values in
     * resolve() or fill(), because translations bypass both.
     */
    protected function supportsTranslations(): bool
    {
        return true;
    }

    /**
     * Determine whether this field type can be a sub-field of a Repeater.
     *
     * Override and return false in a field that needs a real record or its
     * own route, such as relationships and uploads, because repeater items
     * are stored inside one JSON column.
     */
    protected function supportsRepeating(): bool
    {
        return true;
    }

    /**
     * Determine whether this field type can be edited in a list cell.
     *
     * Override and return false in a field whose editor does not fit a cell,
     * or that needs other requests to write, such as uploads.
     */
    public function supportsInlineEditing(): bool
    {
        return true;
    }

    /**
     * Read a stored list from an array cast, a collection cast or a JSON string.
     *
     * @return list<mixed>
     */
    protected function storedList(mixed $value): array
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        } elseif ($value instanceof ArrayObject) {
            $value = $value->getArrayCopy();
        } elseif (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * Get the columns a search matches, as JSON paths for translatable fields.
     *
     * @return list<string>
     */
    public function searchColumns(): array
    {
        if (! $this->isTranslatable) {
            return [$this->attribute];
        }

        return array_map(fn (string $locale): string => "{$this->attribute}->{$locale}", ContentLocales::codes());
    }

    /**
     * Get the column a list is ordered by, in the current content locale for translatable fields.
     */
    public function sortColumn(): string
    {
        return $this->isTranslatable ? "{$this->attribute}->".ContentLocales::current() : $this->attribute;
    }

    public function isVisibleOn(FieldContext $context): bool
    {
        return ! in_array($context, $this->hiddenContexts, true);
    }

    /**
     * Determine whether submitted values may be written to the model.
     */
    public function isWritableOn(FieldContext $context): bool
    {
        return ! $this->isReadonly && $this->isVisibleOn($context);
    }

    /**
     * Get the validation rules for the given context.
     *
     * Type rules always apply. A value is nullable unless the rules contain
     * `required`, which is moved first so its message is the one people see.
     *
     * @return array<int, mixed>
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        $contextRules = $context === FieldContext::Update ? $this->updateRules : $this->creationRules;

        $rules = [
            ...$this->resolveRules($this->rules, $record),
            ...$this->resolveRules($contextRules, $record),
        ];

        $typeRules = $this->typeRules();

        if ($typeRules === []) {
            return $rules;
        }

        if (! in_array('required', $rules, true)) {
            return ['nullable', ...$typeRules, ...$rules];
        }

        return ['required', ...$typeRules, ...array_values(array_filter($rules, fn (mixed $rule): bool => $rule !== 'required'))];
    }

    /**
     * Determine whether the field's rules contain `required` in the given context.
     *
     * Rule closures receive null, as on the create form, because a definition
     * does not belong to one record.
     */
    public function isRequiredOn(FieldContext $context): bool
    {
        return in_array('required', $this->rulesFor($context), true);
    }

    /**
     * Get the validation rules keyed by input path.
     *
     * A translatable field accepts a map of content locales. Its rules apply
     * to each locale, and `required` only to the main one, so other
     * languages can stay empty and fall back to it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $rules = $this->rulesFor($context, $record);

        if (! $this->isTranslatable) {
            return [$this->attribute => $rules === [] ? ['nullable'] : $rules];
        }

        $isRequired = in_array('required', $rules, true);
        $optionalRules = ['nullable', ...array_values(array_filter(
            $rules,
            fn (mixed $rule): bool => $rule !== 'required' && $rule !== 'nullable',
        ))];

        $validationRules = [
            $this->attribute => [$isRequired ? 'required' : 'nullable', 'array:'.implode(',', ContentLocales::codes())],
        ];

        foreach (ContentLocales::codes() as $locale) {
            $validationRules["{$this->attribute}.{$locale}"] = $isRequired && $locale === ContentLocales::main()
                ? $rules
                : $optionalRules;
        }

        return $validationRules;
    }

    /**
     * Get the names validation messages use, keyed by input path.
     *
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        $attributes = [$this->attribute => $this->label];

        if ($this->isTranslatable) {
            foreach (ContentLocales::all() as $locale => $name) {
                $attributes["{$this->attribute}.{$locale}"] = "{$this->label} ({$name})";
            }
        }

        return $attributes;
    }

    /**
     * Get the rules every value of this field type must pass, whatever the host sets.
     *
     * @return array<int, mixed>
     */
    protected function typeRules(): array
    {
        return [];
    }

    /**
     * Get the relationship to eager load for this field.
     */
    public function relationship(): ?string
    {
        return null;
    }

    /**
     * Get the value shown for this field.
     */
    public function resolve(Model $record): mixed
    {
        if ($this->isTranslatable) {
            return $this->resolveTranslations($record);
        }

        return $record->getAttribute($this->attribute);
    }

    /**
     * Get the value in every content locale, with null for missing ones.
     *
     * @return array<string, mixed>
     */
    protected function resolveTranslations(Model $record): array
    {
        $stored = ContentLocales::stored($record, $this->attribute);
        $translations = [];

        foreach (ContentLocales::codes() as $locale) {
            $translations[$locale] = $stored[$locale] ?? null;
        }

        return $translations;
    }

    /**
     * Get text to show instead of the raw value, when they differ.
     *
     * A field holding several keys, such as BelongsToMany, returns a map of key => text.
     *
     * @return string|array<array-key, string>|null
     */
    public function resolveLabel(Model $record): string|array|null
    {
        return null;
    }

    /**
     * Whether the audit log records this field. Fields with no value of their own, such as HasMany and HasOne, are not.
     */
    public function isAuditable(): bool
    {
        return true;
    }

    /**
     * Get the value the audit log compares and stores. The default is the value the detail page shows.
     */
    public function auditValue(Model $record): mixed
    {
        return $this->resolve($record);
    }

    /**
     * Whether the audit log only notes that this field changed, never its values, as for a password.
     */
    public function masksAuditValue(): bool
    {
        return false;
    }

    /**
     * Whether a duplicate copies this field's value to the create form. Fields whose value belongs to one record, such as an uploaded file, cannot.
     */
    public function isDuplicable(): bool
    {
        return true;
    }

    /**
     * Get the value a duplicate starts with on the create form. The default is the value the edit form shows.
     */
    public function duplicateValue(Model $record): mixed
    {
        return $this->resolve($record);
    }

    /**
     * Whether the field can be an export column. Fields that hold no value of their own, or a secret, cannot.
     */
    public function isExportable(): bool
    {
        return true;
    }

    /**
     * Get the value written to an export cell: text, a number, or null for an empty cell.
     *
     * The default is the text lists show instead of the value, then the value
     * itself, in the list's language for a translatable field. Lists of values
     * are written as JSON.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        $label = $this->resolveLabel($record);

        if (is_string($label)) {
            return $label;
        }

        if (is_array($label)) {
            return $label === [] ? null : implode(', ', $label);
        }

        return self::exportCell($this->inExportLocale($this->resolve($record)));
    }

    /**
     * Pick the list's language from a translatable field's map of locale => value, falling back to the main locale.
     */
    protected function inExportLocale(mixed $value): mixed
    {
        if (! $this->isTranslatable || ! is_array($value)) {
            return $value;
        }

        foreach ([ContentLocales::current(), ContentLocales::main()] as $locale) {
            if (filled($value[$locale] ?? null)) {
                return $value[$locale];
            }
        }

        return null;
    }

    /**
     * Turn any resolved value into something a cell can hold.
     */
    protected static function exportCell(mixed $value): string|int|float|bool|null
    {
        return match (true) {
            $value === null, is_string($value), is_int($value), is_float($value), is_bool($value) => $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof Stringable => (string) $value,
            default => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
        };
    }

    /**
     * Get a constraint for the relationship eager loaded on lists, such as the related resource's scope.
     *
     * It receives the relation query, as a `with()` constraint does.
     */
    public function relationshipConstraint(): ?Closure
    {
        return null;
    }

    /**
     * Write a submitted value to the model.
     */
    public function fill(Model $record, mixed $value): void
    {
        if ($this->isTranslatable) {
            $this->fillTranslations($record, is_array($value) ? $value : []);

            return;
        }

        $record->setAttribute($this->attribute, $value);
    }

    /**
     * Write submitted translations over the stored ones.
     *
     * Locales that are no longer configured keep their text, and empty values
     * are removed, so a missing language falls back to the main one.
     *
     * @param  array<array-key, mixed>  $translations
     */
    protected function fillTranslations(Model $record, array $translations): void
    {
        if (method_exists($record, 'setTranslations') && ContentLocales::usesTranslatableTrait($record, $this->attribute)) {
            $record->setTranslations($this->attribute, $translations);

            return;
        }

        $merged = array_filter(
            [...ContentLocales::stored($record, $this->attribute), ...$translations],
            fn (mixed $translation): bool => $translation !== null && $translation !== '',
        );

        if ($merged === []) {
            $record->setAttribute($this->attribute, null);

            return;
        }

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $merged : json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Run after the record is saved with this field's submitted value, such as to remove a replaced file.
     */
    public function afterSave(Model $record): void
    {
        //
    }

    /**
     * Run after the record is deleted, such as to remove a stored file.
     */
    public function afterDelete(Model $record): void
    {
        //
    }

    /**
     * Get the definition sent to the frontend.
     *
     * @return array<string, mixed>
     */
    public function toDefinition(): array
    {
        return [
            'attribute' => $this->attribute,
            'label' => $this->label,
            'component' => $this->component(),
            'sortable' => $this->isSortable(),
            'searchable' => $this->isSearchable(),
            'readonly' => $this->isReadonly,
            'translatable' => $this->isTranslatable,
            'inline_editable' => $this->isInlineEditable,
            'help' => $this->helpText,
            'default' => $this->defaultValue,
            'tab' => $this->tabKey,
            'show_when' => $this->visibilityCondition?->toDefinition(),
            'depends_on' => $this->dependencies,
            'required' => [
                FieldContext::Create->value => $this->isRequiredOn(FieldContext::Create),
                FieldContext::Update->value => $this->isRequiredOn(FieldContext::Update),
            ],
            'visibility' => [
                FieldContext::Index->value => $this->isVisibleOn(FieldContext::Index),
                FieldContext::Detail->value => $this->isVisibleOn(FieldContext::Detail),
                FieldContext::Create->value => $this->isVisibleOn(FieldContext::Create),
                FieldContext::Update->value => $this->isVisibleOn(FieldContext::Update),
            ],
            'meta' => $this->meta(),
        ];
    }

    protected function addVisibilityCondition(Condition $condition): static
    {
        $this->visibilityCondition = $this->visibilityCondition === null
            ? $condition
            : Condition::all($this->visibilityCondition, $condition);

        return $this;
    }

    protected function hideOn(FieldContext $context): static
    {
        $this->hiddenContexts[] = $context;

        return $this;
    }

    /**
     * @param  FieldRules  $rules
     * @return array<int, mixed>
     */
    private function resolveRules(array|Closure $rules, ?Model $record): array
    {
        return $rules instanceof Closure ? $rules($record) : $rules;
    }
}
