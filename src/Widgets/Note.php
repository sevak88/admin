<?php

namespace WebtopUs\Admin\Widgets;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;
use WebtopUs\Admin\Fields\RichText;

/**
 * A block of text, such as a welcome, team notices or help links.
 *
 * The HTML is cleaned with the rich text field's allow-list, so scripts, styles and images never reach the page.
 */
class Note extends Widget
{
    /** @var string|(Closure(?Authenticatable): string)|null */
    private string|Closure|null $content = null;

    private ?string $color = null;

    /**
     * Set the HTML, or a callback receiving the admin user, or null outside a request, that returns it.
     *
     * @param  string|Closure(?Authenticatable): string  $content
     */
    public function content(string|Closure $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Tint the block with a colour from Select::BADGE_COLORS, such as amber for a warning.
     *
     * @throws \InvalidArgumentException For any other colour.
     */
    public function color(string $color): static
    {
        $this->color = self::checkedColor($color);

        return $this;
    }

    public function component(): string
    {
        return 'note';
    }

    public function hasData(): bool
    {
        return false;
    }

    public function data(array $parameters): array
    {
        return [];
    }

    /**
     * @throws LogicException Without content().
     */
    public function meta(): array
    {
        if ($this->content === null) {
            throw new LogicException("The [{$this->key}] note needs content().");
        }

        $html = $this->content instanceof Closure ? ($this->content)($this->viewer) : $this->content;

        return [
            'html' => RichText::sanitize($html),
            'color' => $this->color,
        ];
    }
}
