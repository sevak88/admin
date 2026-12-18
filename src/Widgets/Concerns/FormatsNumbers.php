<?php

namespace WebtopUs\Admin\Widgets\Concerns;

use InvalidArgumentException;

/**
 * How the frontend formats a widget's numbers, with Intl.NumberFormat in the admin's language.
 */
trait FormatsNumbers
{
    /** @var 'number'|'currency'|'percent' */
    protected string $format = 'number';

    protected ?string $currency = null;

    protected ?int $decimals = null;

    protected ?string $prefix = null;

    protected ?string $suffix = null;

    /**
     * Show numbers as amounts in a currency, such as EUR.
     *
     * @throws InvalidArgumentException For a code that is not three letters.
     */
    public function currency(string $currency): static
    {
        if (preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("The currency [{$currency}] must be a three-letter ISO 4217 code.");
        }

        $this->format = 'currency';
        $this->currency = strtoupper($currency);

        return $this;
    }

    /**
     * Show numbers as percentages. A value is the percentage itself, so 25 shows as 25%.
     */
    public function percent(): static
    {
        $this->format = 'percent';
        $this->currency = null;

        return $this;
    }

    /**
     * Show exactly this many decimal places, from 0 to 4.
     *
     * @throws InvalidArgumentException Outside that range.
     */
    public function decimals(int $decimals): static
    {
        if ($decimals < 0 || $decimals > 4) {
            throw new InvalidArgumentException('A widget shows from 0 to 4 decimal places.');
        }

        $this->decimals = $decimals;

        return $this;
    }

    /**
     * Put text before each number, such as "~".
     */
    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Put text after each number, such as "users".
     */
    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * @return array{format: 'number'|'currency'|'percent', currency: ?string, decimals: ?int, prefix: ?string, suffix: ?string}
     */
    protected function numberMeta(): array
    {
        return [
            'format' => $this->format,
            'currency' => $this->currency,
            'decimals' => $this->decimals,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
        ];
    }
}
