<?php

namespace WebtopUs\Admin\Fields;

use LogicException;
use WebtopUs\Admin\Support\IconNames;

/**
 * An icon picked from Lucide, stored by its name, such as `truck`.
 *
 * The icons are a file of their own, which only pages with an icon field load.
 */
class Icon extends PresetSelect
{
    /**
     * Get every icon as name => words.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return IconNames::all();
    }

    public function component(): string
    {
        return 'icon';
    }

    /**
     * Send the names only when they are narrowed or reordered. Otherwise the icons' own file lists them.
     */
    public function meta(): array
    {
        return ['names' => $this->isNarrowed() ? array_keys($this->resolveOptions()) : null];
    }

    /**
     * @throws LogicException Always, because an icon that is not in the file cannot be drawn.
     */
    public function add(array $options): static
    {
        throw new LogicException("The [{$this->attribute}] icon field cannot offer icons outside Lucide.");
    }

    /**
     * @throws LogicException For several icons, which the picker cannot hold.
     */
    public function multiple(bool $isMultiple = true): static
    {
        if ($isMultiple) {
            throw new LogicException("The [{$this->attribute}] icon field holds one icon.");
        }

        return parent::multiple(false);
    }

    /**
     * Export the stored name, which code can use, not its words.
     */
    protected function valueLabels(): array
    {
        return [];
    }

    protected function presetOptions(): array
    {
        return self::all();
    }
}
