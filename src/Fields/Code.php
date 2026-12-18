<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use JsonException;
use LogicException;

/**
 * Code or other text that keeps its spacing, in a monospace editor with line numbers.
 *
 * With json() it must be valid JSON. A column with an array, object or
 * collection cast gets the value, and any other column the text as typed.
 */
class Code extends Field
{
    private const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    private bool $isJson = false;

    private int $rows = 10;

    private int $tabSize = 4;

    /**
     * Code would crowd the list, so it starts hidden there.
     */
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex();
    }

    public function component(): string
    {
        return 'code';
    }

    /**
     * Accept only valid JSON, and show a stored value indented.
     *
     * @throws LogicException When the field is translatable.
     */
    public function json(bool $isJson = true): static
    {
        if ($isJson && $this->isTranslatable) {
            throw new LogicException("The [{$this->attribute}] code field cannot be both JSON and translatable.");
        }

        $this->isJson = $isJson;

        return $this;
    }

    /**
     * Set the editor's height in lines.
     */
    public function rows(int $rows): static
    {
        $this->rows = max(2, $rows);

        return $this;
    }

    /**
     * Set how many spaces the Tab key types, from 1 to 8.
     *
     * @throws InvalidArgumentException When it is outside that.
     */
    public function tabSize(int $tabSize): static
    {
        if ($tabSize < 1 || $tabSize > 8) {
            throw new InvalidArgumentException("A tab is 1 to 8 spaces, [{$tabSize}] given.");
        }

        $this->tabSize = $tabSize;

        return $this;
    }

    public function meta(): array
    {
        return ['json' => $this->isJson, 'rows' => $this->rows, 'tab_size' => $this->tabSize];
    }

    /**
     * Get the text, with a value from a cast column written as indented JSON.
     *
     * The stored text is read rather than the cast value, because a PHP array
     * cannot tell an empty object from an empty list.
     */
    public function resolve(Model $record): mixed
    {
        if (! $this->isJson) {
            return parent::resolve($record);
        }

        $value = $record->getAttribute($this->attribute);

        if ($value === null || $value === '') {
            return null;
        }

        if (! $this->storesValue($record)) {
            return is_string($value) ? $value : self::encode($value);
        }

        $raw = $record->getAttributes()[$this->attribute] ?? null;

        try {
            return self::encode(is_string($raw) ? json_decode($raw, flags: JSON_THROW_ON_ERROR) : $value);
        } catch (JsonException) {
            // Such as an encrypted cast, whose stored text is not JSON.
            return self::encode($value);
        }
    }

    public function fill(Model $record, mixed $value): void
    {
        if (! $this->isJson || ! is_string($value) || ! $this->storesValue($record)) {
            parent::fill($record, $value === '' ? null : $value);

            return;
        }

        // Objects stay objects, so {} is not stored as [].
        $record->setAttribute($this->attribute, json_decode($value));
    }

    protected function typeRules(): array
    {
        return ['string', ...($this->isJson ? ['json'] : [])];
    }

    /**
     * JSON is transformed on the way in and out.
     */
    protected function supportsTranslations(): bool
    {
        return ! $this->isJson;
    }

    /**
     * An editor with line numbers does not fit a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * Whether the column's cast takes the value rather than its text. A repeater item keeps the text.
     */
    private function storesValue(Model $record): bool
    {
        return ! $record instanceof RepeaterItem && $record->hasCast($this->attribute);
    }

    private static function encode(mixed $value): ?string
    {
        return json_encode($value, self::JSON_FLAGS) ?: null;
    }
}
