<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A value people can replace but never read back, such as an API token.
 *
 * Unlike Password it is stored as typed, so code can still use it. The
 * browser only learns whether a value is set. An empty input keeps the
 * stored value, and clearable() offers a way to remove it.
 */
class Secret extends Field
{
    /** The value the form sends to remove the stored secret. */
    public const CLEAR = ['clear' => true];

    private bool $isClearable = false;

    public function component(): string
    {
        return 'secret';
    }

    /**
     * Offer a button on the edit form that removes the stored value.
     */
    public function clearable(): static
    {
        $this->isClearable = true;

        return $this;
    }

    public function meta(): array
    {
        return ['clearable' => $this->isClearable];
    }

    /**
     * Never send the value to the browser.
     */
    public function resolve(Model $record): mixed
    {
        return null;
    }

    /**
     * Tell the browser only whether a value is stored.
     */
    public function resolveLabel(Model $record): string
    {
        $value = $record->getAttribute($this->attribute);

        return __($value === null || $value === '' ? 'admin::ui.secret_not_set' : 'admin::ui.secret_set');
    }

    /**
     * Replace the stored value with new text, keep it when the input is empty, and remove it on CLEAR.
     */
    public function fill(Model $record, mixed $value): void
    {
        if ($this->isClearable && $value === self::CLEAR) {
            $record->setAttribute($this->attribute, null);

            return;
        }

        if (! is_string($value) || $value === '') {
            return;
        }

        $record->setAttribute($this->attribute, $value);
    }

    /**
     * Text, or CLEAR when the field is clearable.
     */
    protected function typeRules(): array
    {
        return [function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) || ($this->isClearable && $value === self::CLEAR)) {
                return;
            }

            $fail(__('validation.string', ['attribute' => $this->label]));
        }];
    }

    /**
     * A search or sort would let people probe the value.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * A secret inside a JSON list cannot be kept when the input is left empty.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * The list only shows whether a value is set.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * Never copied to a duplicate.
     */
    public function isDuplicable(): bool
    {
        return false;
    }

    /**
     * The audit log compares a fingerprint of the stored value, and only notes that it changed.
     */
    public function auditValue(Model $record): mixed
    {
        $stored = $record->getAttribute($this->attribute);

        return $stored === null || $stored === '' ? null : hash('sha256', (string) $stored);
    }

    public function masksAuditValue(): bool
    {
        return true;
    }
}
