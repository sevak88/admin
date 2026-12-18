<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class Password extends Field
{
    /** The shortest and longest password the generator may produce. */
    public const GENERATOR_LENGTHS = [8, 128];

    private ?int $generatorLength = null;

    /**
     * A password is never shown, so it starts hidden on the list and the detail page.
     */
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex()->hideFromDetail();
    }

    public function component(): string
    {
        return 'password';
    }

    /**
     * Show a button that fills the input with a random password of this length.
     *
     * @throws InvalidArgumentException When the length is outside GENERATOR_LENGTHS.
     */
    public function withGenerator(int $length = 20): static
    {
        [$shortest, $longest] = self::GENERATOR_LENGTHS;

        if ($length < $shortest || $length > $longest) {
            throw new InvalidArgumentException("Generated passwords must be {$shortest} to {$longest} characters long.");
        }

        $this->generatorLength = $length;

        return $this;
    }

    public function meta(): array
    {
        return ['generator' => $this->generatorLength === null ? null : ['length' => $this->generatorLength]];
    }

    /**
     * A search or sort on the hash would let people probe it.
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

    protected function typeRules(): array
    {
        return ['string'];
    }

    /**
     * Never send the stored hash to the browser.
     */
    public function resolve(Model $record): mixed
    {
        return null;
    }

    /**
     * Hash a new password, and keep the stored one when the input is left empty.
     *
     * A `hashed` cast on the model keeps a value that is already hashed, so it is not hashed twice.
     */
    public function fill(Model $record, mixed $value): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $record->setAttribute($this->attribute, Hash::make($value));
    }

    /**
     * A hash inside a JSON list cannot be kept when the input is left empty.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Lists never show a password, so there is no cell to edit.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * A password hash is never exported.
     */
    public function isExportable(): bool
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
