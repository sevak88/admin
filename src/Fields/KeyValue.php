<?php

namespace WebtopUs\Admin\Fields;

use ArrayObject;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Names and values people add themselves, stored as a JSON object such as {"color": "red"}.
 *
 * The API value is a list of {key, value} rows, because JavaScript reorders
 * numeric object keys. The column must be JSON, or the model needs an array cast.
 */
class KeyValue extends Field
{
    private const MAX_KEY_LENGTH = 255;

    private ?string $keyLabel = null;

    private ?string $valueLabel = null;

    private ?int $maxRows = null;

    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->defaultValue = [];
    }

    public function component(): string
    {
        return 'key-value';
    }

    /**
     * Name the column of keys, which is Key unless set.
     */
    public function keyLabel(string $keyLabel): static
    {
        $this->keyLabel = $keyLabel;

        return $this;
    }

    /**
     * Name the column of values, which is Value unless set.
     */
    public function valueLabel(string $valueLabel): static
    {
        $this->valueLabel = $valueLabel;

        return $this;
    }

    /**
     * Allow at most this many rows. The form hides its Add button at the limit.
     */
    public function maxRows(int $maxRows): static
    {
        if ($maxRows < 1) {
            throw new InvalidArgumentException("The maximum number of rows must be at least 1, [{$maxRows}] given.");
        }

        $this->maxRows = $maxRows;

        return $this;
    }

    /**
     * Set the values the create form starts with, as key => value.
     *
     * @throws InvalidArgumentException When the default is not an array.
     */
    public function default(mixed $defaultValue): static
    {
        if (! is_array($defaultValue)) {
            throw new InvalidArgumentException("The default of the [{$this->attribute}] field must be an array of key => value.");
        }

        return parent::default($this->toRows($defaultValue));
    }

    public function meta(): array
    {
        return [
            'key_label' => $this->resolvedKeyLabel(),
            'value_label' => $this->resolvedValueLabel(),
            'max_rows' => $this->maxRows,
            'owns_item_errors' => true,
        ];
    }

    /**
     * An object in a JSON column cannot be ordered or matched.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * @return list<array{key: string, value: string}>
     */
    public function resolve(Model $record): array
    {
        return $this->toRows($this->storedMap($record));
    }

    /**
     * Write the rows as one object, replacing the stored one.
     *
     * A value whose text is unchanged keeps its stored type, so a number, a
     * boolean or a nested list written by other code survives a save.
     */
    public function fill(Model $record, mixed $value): void
    {
        $stored = $this->storedMap($record);
        $map = [];

        foreach (is_array($value) ? $value : [] as $row) {
            if (! is_array($row) || ! is_scalar($row['key'] ?? null)) {
                continue;
            }

            $key = (string) $row['key'];
            $text = is_scalar($row['value'] ?? null) ? (string) $row['value'] : '';

            $map[$key] = array_key_exists($key, $stored) && $this->toText($stored[$key]) === $text ? $stored[$key] : $text;
        }

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $map : json_encode((object) $map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Keys are compared as text, so `1` and `01` are two keys.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        return [
            ...parent::validationRules($context, $record),
            "{$this->attribute}.*" => ['required', 'array:key,value'],
            "{$this->attribute}.*.key" => ['required', 'string', 'max:'.self::MAX_KEY_LENGTH, 'distinct:strict'],
            "{$this->attribute}.*.value" => ['nullable', 'string'],
        ];
    }

    /**
     * Name row errors by position, such as `Settings #2 Key`.
     */
    public function validationAttributes(): array
    {
        $attributes = parent::validationAttributes();
        $attributes["{$this->attribute}.*"] = __('admin::ui.repeater_item_attribute', ['field' => $this->label]);

        foreach (['key' => $this->resolvedKeyLabel(), 'value' => $this->resolvedValueLabel()] as $part => $label) {
            $attributes["{$this->attribute}.*.{$part}"] = __('admin::ui.repeater_sub_field_attribute', ['field' => $this->label, 'sub_field' => $label]);
        }

        return $attributes;
    }

    protected function typeRules(): array
    {
        return ['array', 'list', ...($this->maxRows === null ? [] : ["max:{$this->maxRows}"])];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * A repeater item is written without its stored value, so types could not be kept.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Rows of inputs do not fit in a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * Export the rows as `key: value`, joined by commas.
     */
    public function exportValue(Model $record): ?string
    {
        $rows = array_map(fn (array $row): string => "{$row['key']}: {$row['value']}", $this->resolve($record));

        return $rows === [] ? null : implode(', ', $rows);
    }

    private function resolvedKeyLabel(): string
    {
        return $this->keyLabel ?? __('admin::ui.key_value_key');
    }

    private function resolvedValueLabel(): string
    {
        return $this->valueLabel ?? __('admin::ui.key_value_value');
    }

    /**
     * Read the stored object from any array, object or collection cast, or a JSON string.
     *
     * @return array<array-key, mixed>
     */
    private function storedMap(Model $record): array
    {
        $value = $record->getAttribute($this->attribute);

        $value = match (true) {
            $value instanceof Arrayable => $value->toArray(),
            $value instanceof ArrayObject => $value->getArrayCopy(),
            is_string($value) => json_decode($value, true),
            is_object($value) => json_decode((string) json_encode($value), true),
            default => $value,
        };

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<array-key, mixed>  $map
     * @return list<array{key: string, value: string}>
     */
    private function toRows(array $map): array
    {
        $rows = [];

        foreach ($map as $key => $value) {
            $rows[] = ['key' => (string) $key, 'value' => $this->toText($value)];
        }

        return $rows;
    }

    /**
     * Show a boolean as true or false, null as empty text, and anything nested as JSON.
     */
    private function toText(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
