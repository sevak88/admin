<?php

namespace WebtopUs\Admin\Actions;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Turns on the Duplicate button for a resource's records, and sets how a copy is made.
 *
 * Return one from Resource::duplicate(). By default, Duplicate opens the create
 * form filled with the record's values, and nothing is saved until the admin
 * saves it, so validation runs as for any new record. using() changes those
 * values. handle() replaces the form with your own code, which makes the copy
 * on the server and returns it. A subclass may override values(), or run() with
 * usesHandler().
 *
 * @phpstan-consistent-constructor
 */
class Duplicate
{
    /** @var list<string> */
    protected array $exceptAttributes = [];

    /** @var (Closure(array<string, mixed>, Model): array<string, mixed>)|null */
    protected ?Closure $valuesCallback = null;

    /** @var (Closure(Model): Model)|null */
    protected ?Closure $handler = null;

    protected ?string $confirmation = null;

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $userCondition = null;

    public static function make(): static
    {
        return new static;
    }

    /**
     * Leave these attributes empty on the copy, such as a view counter or a publication date.
     *
     * @param  array<int, string>  $attributes
     */
    public function except(array $attributes): static
    {
        $this->exceptAttributes = array_values($attributes);

        return $this;
    }

    /**
     * Change the values the create form starts with. The callback gets them, keyed by attribute, and the original record.
     *
     * @param  Closure(array<string, mixed>, Model): array<string, mixed>  $callback
     */
    public function using(Closure $callback): static
    {
        $this->valuesCallback = $callback;

        return $this;
    }

    /**
     * Make the copy with your own code instead of the create form, such as replicate() with files and relationships.
     *
     * The callback gets the original record and returns the saved copy. The admin then opens the copy's edit form.
     *
     * @param  Closure(Model): Model  $handler
     */
    public function handle(Closure $handler): static
    {
        $this->handler = $handler;

        return $this;
    }

    /**
     * Ask before handle() runs. Without text, a general question is asked. The create form never asks, because it saves nothing.
     */
    public function confirm(?string $text = null): static
    {
        $this->confirmation = $text ?? __('admin::ui.duplicate_confirm_body');

        return $this;
    }

    /**
     * Offer duplication only to admins the callback accepts. Checked again when it runs.
     *
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function canRun(Closure $callback): static
    {
        $this->userCondition = $callback;

        return $this;
    }

    public function isAvailableTo(?Authenticatable $user): bool
    {
        return $this->userCondition === null || ($user !== null && ($this->userCondition)($user) === true);
    }

    /**
     * Whether the copy is made on the server by handle() or run(), rather than through the create form.
     *
     * A subclass that overrides run() returns true here too.
     */
    public function usesHandler(): bool
    {
        return $this->handler !== null;
    }

    /**
     * Get the fields copied to the create form: those it can write, minus except() and fields that cannot be copied.
     *
     * @return list<Field>
     *
     * @throws LogicException When except() names an attribute no field has.
     */
    public function fieldsFor(AdminResource $resource): array
    {
        foreach ($this->exceptAttributes as $attribute) {
            if ($resource->field($attribute) === null) {
                throw new LogicException($resource::class." leaves [{$attribute}] out of duplicates, but no field in fields() has that attribute.");
            }
        }

        return array_values(array_filter(
            $resource->writableFieldsFor(FieldContext::Create),
            fn (Field $field): bool => $field->isDuplicable() && ! in_array($field->attribute, $this->exceptAttributes, true),
        ));
    }

    /**
     * Get the create form's starting values and labels for a copy of the record.
     *
     * @return array{fields: array<string, mixed>, labels: array<string, mixed>}
     */
    public function values(AdminResource $resource, Model $record): array
    {
        $values = [];
        $labels = [];

        foreach ($this->fieldsFor($resource) as $field) {
            $values[$field->attribute] = $field->duplicateValue($record);

            $label = $field->resolveLabel($record);

            // A map of key => text is sent as an object, because JSON renumbers arrays with numeric keys.
            if ($label !== null) {
                $labels[$field->attribute] = is_array($label) ? (object) $label : $label;
            }
        }

        if ($this->valuesCallback !== null) {
            $values = ($this->valuesCallback)($values, $record);
        }

        return ['fields' => $values, 'labels' => $labels];
    }

    /**
     * Make the copy on the server. Only called when usesHandler() is true.
     *
     * @throws LogicException When there is no handler.
     */
    public function run(Model $record): Model
    {
        if ($this->handler === null) {
            throw new LogicException(static::class.' needs ->handle() or its own run() method to duplicate on the server.');
        }

        return ($this->handler)($record);
    }

    /**
     * @return array{mode: string, confirm: string|null}
     */
    public function toDefinition(): array
    {
        return [
            'mode' => $this->usesHandler() ? 'handler' : 'form',
            'confirm' => $this->usesHandler() ? $this->confirmation : null,
        ];
    }
}
