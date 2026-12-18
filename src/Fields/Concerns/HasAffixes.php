<?php

namespace WebtopUs\Admin\Fields\Concerns;

/**
 * Fixed text before and after a value, such as a currency sign or a unit.
 *
 * It is only shown, and is never part of the stored, validated or exported value.
 */
trait HasAffixes
{
    private ?string $prefix = null;

    private ?string $suffix = null;

    /**
     * Show text before the value, such as `#`. Include a space when there should be one.
     */
    public function prefix(?string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /**
     * Show text after the value, such as `%` or ` kg`. Include a space when there should be one.
     */
    public function suffix(?string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * Get the affixes that are set, for meta().
     *
     * @return array<string, string>
     */
    private function affixes(): array
    {
        return array_filter(['prefix' => $this->prefix, 'suffix' => $this->suffix], fn (?string $affix): bool => $affix !== null && $affix !== '');
    }
}
