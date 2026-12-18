<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use WebtopUs\Admin\Support\MarkdownRenderer;

/**
 * Text written as Markdown, with a toolbar and a preview, and shown formatted.
 *
 * The Markdown is stored as typed. The HTML is made on the server each time,
 * with any HTML inside it escaped.
 */
class Markdown extends Field
{
    public const TOOLBAR = ['bold', 'italic', 'heading', 'link', 'image', 'list', 'ordered-list', 'quote', 'code'];

    public const MAX_LENGTH = 200000;

    private int $rows = 10;

    private bool $allowsImages = false;

    /** @var list<string>|null */
    private ?array $toolbar = null;

    /**
     * Long text would crowd the list, so it starts hidden there.
     */
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex();
    }

    public function component(): string
    {
        return 'markdown';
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
     * Show images, from http, https or relative addresses, and offer a button for them. Otherwise only their text shows.
     */
    public function allowImages(bool $allowsImages = true): static
    {
        $this->allowsImages = $allowsImages;

        return $this;
    }

    /**
     * Choose the toolbar's buttons, in order, from TOOLBAR. An empty list hides it.
     *
     * @param  list<string>  $buttons
     *
     * @throws InvalidArgumentException For a button that does not exist.
     */
    public function toolbar(array $buttons): static
    {
        foreach ($buttons as $button) {
            if (! in_array($button, self::TOOLBAR, true)) {
                throw new InvalidArgumentException("Markdown has no [{$button}] button. It has: ".implode(', ', self::TOOLBAR).'.');
            }
        }

        $this->toolbar = array_values(array_unique($buttons));

        return $this;
    }

    public function meta(): array
    {
        return [
            'rows' => $this->rows,
            'images' => $this->allowsImages,
            'toolbar' => array_values(array_filter($this->toolbar ?? self::TOOLBAR, fn (string $button): bool => $button !== 'image' || $this->allowsImages)),
        ];
    }

    /**
     * Send the formatted text as the label, so the value stays Markdown.
     */
    public function resolveLabel(Model $record): ?string
    {
        $value = $this->resolve($record);

        return is_string($value) ? MarkdownRenderer::render($value, $this->allowsImages) : null;
    }

    /**
     * Export the Markdown itself.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        return self::exportCell($this->resolve($record));
    }

    protected function typeRules(): array
    {
        return ['string', 'max:'.self::MAX_LENGTH];
    }

    /**
     * Labels hold one text, so a formatted one per language cannot be sent.
     */
    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * An editor with a toolbar does not fit a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }
}
