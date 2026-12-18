<?php

namespace WebtopUs\Admin\Navigation;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use WebtopUs\Admin\Support\IconNames;

/**
 * A heading in the sidebar that opens and closes to show the resources returning its key from Resource::group().
 */
final class NavigationGroup
{
    private string|Closure|null $label = null;

    private string $icon = 'folder';

    private bool $isCollapsed = false;

    private function __construct(public readonly string $key) {}

    /**
     * Start a group. Resources join it by returning the key from group().
     *
     * @throws InvalidArgumentException When the key is not a lowercase slug, such as `shop` or `order-history`.
     */
    public static function make(string $key): self
    {
        if (preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $key) !== 1) {
            throw new InvalidArgumentException("The navigation group [{$key}] must be a lowercase slug, such as shop or order-history.");
        }

        return new self($key);
    }

    /**
     * The group's name in the sidebar. Pass a closure, such as fn () => __('Shop'), so the name follows the admin's language.
     * Without one, the key is used, such as Order History for `order-history`.
     *
     * @param  string|(Closure(): string)  $label
     */
    public function label(string|Closure $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The group's icon, any Lucide icon name. The collapsed sidebar shows only this icon.
     *
     * @throws InvalidArgumentException For a name that is not a Lucide icon.
     */
    public function icon(string $icon): self
    {
        $this->icon = IconNames::checked($icon);

        return $this;
    }

    /**
     * Show the group closed until an admin opens it. Each browser then remembers whether it is open,
     * and the group holding the current page always opens.
     */
    public function collapsed(bool $isCollapsed = true): self
    {
        $this->isCollapsed = $isCollapsed;

        return $this;
    }

    public function resolveLabel(): string
    {
        if ($this->label instanceof Closure) {
            return ($this->label)();
        }

        return $this->label ?? Str::headline($this->key);
    }

    public function resolveIcon(): string
    {
        return $this->icon;
    }

    public function isCollapsed(): bool
    {
        return $this->isCollapsed;
    }

    /**
     * @return array{key: string, label: string, icon: string, collapsed: bool}
     */
    public function toDefinition(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->resolveLabel(),
            'icon' => $this->icon,
            'collapsed' => $this->isCollapsed,
        ];
    }
}
