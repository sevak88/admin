<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * An amount of money in one currency, stored in a decimal column or, with minorUnits(), as integer cents.
 *
 * Values travel as decimal strings with fixed places, such as "1299.50",
 * and are converted with string maths, so no float rounding creeps in.
 */
class Price extends Field
{
    private ?string $currencyCode = null;

    private int $decimalPlaces = 2;

    private bool $usesMinorUnits = false;

    private int|float|string|null $min = null;

    private int|float|string|null $max = null;

    public function component(): string
    {
        return 'price';
    }

    /**
     * Set the ISO 4217 currency code, such as EUR, used to format the amount.
     *
     * @throws InvalidArgumentException When the code is not three letters.
     */
    public function currency(string $currencyCode): static
    {
        if (preg_match('/^[a-z]{3}$/i', $currencyCode) !== 1) {
            throw new InvalidArgumentException("Currency [{$currencyCode}] must be a three-letter ISO 4217 code, such as EUR.");
        }

        $this->currencyCode = strtoupper($currencyCode);

        return $this;
    }

    /**
     * Set the number of decimal places, from 0 to 4. The default is 2.
     *
     * @throws InvalidArgumentException When the number is outside 0 to 4.
     */
    public function decimals(int $decimalPlaces): static
    {
        if ($decimalPlaces < 0 || $decimalPlaces > 4) {
            throw new InvalidArgumentException("A price has 0 to 4 decimal places, [{$decimalPlaces}] given.");
        }

        $this->decimalPlaces = $decimalPlaces;

        return $this;
    }

    /**
     * Store the amount as an integer in the smallest unit, such as cents, instead of a decimal.
     */
    public function minorUnits(bool $usesMinorUnits = true): static
    {
        $this->usesMinorUnits = $usesMinorUnits;

        return $this;
    }

    /**
     * Set the lowest amount allowed, in the main unit, such as euros.
     */
    public function min(int|float|string $min): static
    {
        $this->min = $min;

        return $this;
    }

    /**
     * Set the highest amount allowed, in the main unit, such as euros.
     */
    public function max(int|float|string $max): static
    {
        $this->max = $max;

        return $this;
    }

    public function meta(): array
    {
        return [
            'currency' => $this->currencyCode,
            'decimals' => $this->decimalPlaces,
            'min' => $this->min,
            'max' => $this->max,
        ];
    }

    /**
     * Get the amount as a decimal string with fixed places, such as "19.99", or null.
     */
    public function resolve(Model $record): ?string
    {
        $value = parent::resolve($record);

        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        if ($this->usesMinorUnits) {
            return $this->fromMinorUnits((int) $value);
        }

        return $this->toFixedDecimal($value);
    }

    /**
     * Store the validated amount as a decimal string, or as integer minor units.
     */
    public function fill(Model $record, mixed $value): void
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            parent::fill($record, null);

            return;
        }

        $decimal = $this->toFixedDecimal($value);

        parent::fill($record, $this->usesMinorUnits ? (int) str_replace('.', '', $decimal) : $decimal);
    }

    /**
     * A price with no decimal places uses `integer`, whose message reads better than "0-0 decimal places".
     */
    protected function typeRules(): array
    {
        return [
            'numeric',
            $this->decimalPlaces === 0 ? 'integer' : "decimal:0,{$this->decimalPlaces}",
            ...($this->min === null ? [] : ["min:{$this->min}"]),
            ...($this->max === null ? [] : ["max:{$this->max}"]),
        ];
    }

    /**
     * An amount is one number for every language.
     */
    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Pad or round a number to exactly the field's decimal places, as a string.
     *
     * Validated input never has more places than allowed, so only a value
     * stored by other code with more places is rounded, through sprintf().
     */
    private function toFixedDecimal(int|float|string $value): string
    {
        $text = is_float($value) ? sprintf('%.'.($this->decimalPlaces + 4).'F', $value) : trim((string) $value);

        if (preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $text, $parts) !== 1) {
            return sprintf('%.'.$this->decimalPlaces.'F', (float) $value);
        }

        [, $sign, $whole, $fraction] = $parts + [3 => ''];
        $fraction = rtrim($fraction, '0');

        if (strlen($fraction) > $this->decimalPlaces) {
            return sprintf('%.'.$this->decimalPlaces.'F', (float) $text);
        }

        $whole = ltrim($whole, '0') === '' ? '0' : ltrim($whole, '0');
        $isZero = $whole === '0' && trim($fraction, '0') === '';
        $sign = $isZero ? '' : $sign;

        return $this->decimalPlaces === 0
            ? $sign.$whole
            : $sign.$whole.'.'.str_pad($fraction, $this->decimalPlaces, '0');
    }

    /**
     * Turn integer minor units, such as 1999, into a decimal string, such as "19.99".
     */
    private function fromMinorUnits(int $minorUnits): string
    {
        $sign = $minorUnits < 0 ? '-' : '';
        $digits = str_pad((string) abs($minorUnits), $this->decimalPlaces + 1, '0', STR_PAD_LEFT);

        if ($this->decimalPlaces === 0) {
            return $sign.$digits;
        }

        return $sign.substr($digits, 0, -$this->decimalPlaces).'.'.substr($digits, -$this->decimalPlaces);
    }

    /**
     * Export the amount as a number in major units, such as 12.5 for 12.50.
     */
    public function exportValue(Model $record): ?float
    {
        $amount = $this->resolve($record);

        return $amount === null ? null : (float) $amount;
    }
}
