<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class RichText extends Field
{
    /**
     * Elements the editor produces, with the attributes each may keep.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED_ELEMENTS = [
        'p' => [], 'br' => [], 'hr' => [],
        'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'em' => [], 'u' => [], 's' => [], 'code' => [], 'pre' => [],
        'blockquote' => [], 'ul' => [], 'ol' => ['start'], 'li' => [],
        'a' => ['href'],
    ];

    /**
     * Wrappers removed with their text kept, as in pasted or older HTML. Anything else not allowed is dropped with its content.
     *
     * @var list<string>
     */
    public const UNWRAPPED_ELEMENTS = [
        'span', 'font', 'div', 'nobr', 'dir', 'center', 'small', 'big', 'sub', 'sup', 'mark', 'abbr', 'acronym', 'cite',
        'q', 'dfn', 'kbd', 'samp', 'var', 'tt', 'time', 'data', 'bdi', 'bdo', 'ins', 'del', 'strike', 'label',
        'section', 'article', 'aside', 'header', 'footer', 'main', 'nav', 'figure', 'figcaption', 'address',
        'details', 'summary', 'dl', 'dt', 'dd', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th',
        'h1', 'h5', 'h6',
    ];

    /** Link schemes a saved link may use. Relative links are allowed too. */
    public const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Image schemes allowImages() accepts. Relative image paths are allowed too, data: URIs are not. */
    public const IMAGE_SCHEMES = ['http', 'https'];

    /** Attributes allowAttributes() never accepts, because they can run code or restyle the page. */
    public const FORBIDDEN_ATTRIBUTES = ['style', 'srcdoc', 'formaction', 'srcset'];

    /**
     * Elements fullHtml() still removes with their content: they style or load the whole page, or take input inside the admin's form.
     *
     * @var list<string>
     */
    public const FULL_HTML_DROPPED_ELEMENTS = [
        'style', 'link', 'base', 'head', 'title', 'template', 'portal',
        'form', 'input', 'select', 'selectmenu', 'option', 'optgroup', 'datalist', 'textarea', 'button',
    ];

    /**
     * Attributes fullHtml() still removes: a redirect or refresh, tracking pings, stolen focus and editable regions.
     *
     * @var list<string>
     */
    public const FULL_HTML_DROPPED_ATTRIBUTES = ['http-equiv', 'ping', 'autofocus', 'contenteditable'];

    private static ?HtmlSanitizer $sanitizer = null;

    private static ?HtmlSanitizer $fullHtmlSanitizer = null;

    /** @var array<string, HtmlSanitizer> Sanitizers for fields with their own allow-list, keyed by it. */
    private static array $fieldSanitizers = [];

    private bool $allowsImages = false;

    private bool $keepsFullHtml = false;

    private ?string $editor = null;

    /** @var array<string, list<string>> */
    private array $extraAttributes = [];

    /**
     * Rich text would crowd the list, so it starts hidden there.
     */
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->hideFromIndex();
    }

    public function component(): string
    {
        return 'rich-text';
    }

    /**
     * Choose the editor for this field: tiptap, quill, suneditor, or a name a plugin registers with window.Admin.editor().
     *
     * Without it, the field uses `admin.rich_text.editor`. The browser falls back to tiptap for a name nothing registered.
     *
     * @throws InvalidArgumentException For a name that is not lowercase letters, digits and hyphens.
     */
    public function editor(string $name): static
    {
        $this->editor = self::validEditorName($name);

        return $this;
    }

    /**
     * The editor this field uses, from editor() or the config.
     *
     * @throws InvalidArgumentException When the configured name is not lowercase letters, digits and hyphens.
     */
    public function editorName(): string
    {
        return $this->editor ?? self::validEditorName((string) config('admin.rich_text.editor', 'tiptap'));
    }

    private static function validEditorName(string $name): string
    {
        if (preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
            throw new InvalidArgumentException("[{$name}] is not a valid rich text editor name.");
        }

        return $name;
    }

    /**
     * Keep images, with src and alt, and add an image button to the editor.
     *
     * Sources must be http, https or relative. Add attributes such as data-src with allowAttributes().
     */
    public function allowImages(): static
    {
        $this->allowsImages = true;

        return $this;
    }

    /**
     * Keep all static HTML, for content written as HTML or in another editor: any element, with its standard attributes,
     * including style, class, id, target and rel, and images.
     *
     * Scripts, event handlers, javascript: links, frames, forms and the elements in FULL_HTML_DROPPED_ELEMENTS are still
     * removed. Inline styles can change how the page looks, so use it where the people editing are trusted with layout.
     * SunEditor keeps this markup while editing. TipTap and Quill still rewrite it to their own formatting.
     */
    public function fullHtml(): static
    {
        $this->keepsFullHtml = true;

        return $this;
    }

    public function keepsFullHtml(): bool
    {
        return $this->keepsFullHtml;
    }

    /**
     * Keep more attributes on allowed elements, such as classes on paragraphs or data-src on images.
     *
     * The editor keeps them too, and a new paragraph made with Enter copies the one before it.
     *
     * @param  array<string, list<string>>  $attributes  Element => attribute names
     *
     * @throws InvalidArgumentException For an element the field does not allow, or an event handler, style or other forbidden attribute.
     */
    public function allowAttributes(array $attributes): static
    {
        foreach ($attributes as $element => $names) {
            $element = strtolower($element);

            if (! array_key_exists($element, self::ALLOWED_ELEMENTS) && $element !== 'img') {
                throw new InvalidArgumentException("[{$element}] is not an element rich text keeps.");
            }

            foreach ($names as $name) {
                $name = strtolower($name);

                if (str_starts_with($name, 'on') || in_array($name, self::FORBIDDEN_ATTRIBUTES, true) || preg_match('/^[a-z][a-z0-9-]*$/', $name) !== 1) {
                    throw new InvalidArgumentException("The [{$name}] attribute cannot be allowed on rich text.");
                }

                $this->extraAttributes[$element] = array_values(array_unique([...$this->extraAttributes[$element] ?? [], $name]));
            }
        }

        return $this;
    }

    /**
     * The browser reads these to load the editor, add the image button and keep the extra attributes.
     */
    public function meta(): array
    {
        return [
            'editor' => $this->editorName(),
            'images' => $this->allowsImages || $this->keepsFullHtml,
            'fullHtml' => $this->keepsFullHtml,
            'attributes' => (object) $this->extraAttributes,
        ];
    }

    protected function typeRules(): array
    {
        return ['string'];
    }

    /**
     * Clean the stored HTML before sending it, because it may not have been saved through the admin.
     */
    public function resolve(Model $record): mixed
    {
        $value = parent::resolve($record);

        if (is_array($value)) {
            return array_map(fn (mixed $translation): ?string => $this->sanitizeValue($translation), $value);
        }

        return $this->sanitizeValue($value);
    }

    /**
     * Clean the submitted HTML, in every locale for a translatable field.
     */
    public function fill(Model $record, mixed $value): void
    {
        if (is_array($value)) {
            $value = array_map(fn (mixed $translation): ?string => $this->sanitizeValue($translation), $value);
        } else {
            $value = $this->sanitizeValue($value);
        }

        parent::fill($record, $value);
    }

    /**
     * Keep only the elements and link schemes the editor produces.
     *
     * Markup with no text, such as the empty paragraph an editor leaves, becomes null.
     */
    public static function sanitize(mixed $html): ?string
    {
        return self::clean($html, self::sanitizer());
    }

    /**
     * Clean HTML with this field's allow-list: the default one, plus images and attributes it allows.
     */
    public function sanitizeValue(mixed $html): ?string
    {
        if ($this->keepsFullHtml) {
            return self::clean($html, self::$fullHtmlSanitizer ??= new HtmlSanitizer(self::fullHtmlConfig()), keepTags: true);
        }

        if (! $this->allowsImages && $this->extraAttributes === []) {
            return static::sanitize($html);
        }

        return self::clean($html, $this->fieldSanitizer());
    }

    /**
     * @param  bool  $keepTags  Keep b and i as they are, instead of writing them as strong and em.
     */
    private static function clean(mixed $html, HtmlSanitizer $sanitizer, bool $keepTags = false): ?string
    {
        if (! is_string($html) || $html === '') {
            return null;
        }

        if (! $keepTags) {
            // b and i mean the same as strong and em, which the editor writes, so keep them as those.
            $html = (string) preg_replace(['#<(/?)b(?=[\s>/])#i', '#<(/?)i(?=[\s>/])#i'], ['<$1strong', '<$1em'], $html);
        }

        $sanitized = trim($sanitizer->sanitize($html));

        // The sanitizer blanks an unsafe image source but keeps the tag, so drop images left without one.
        $sanitized = trim((string) preg_replace('#<img\b(?![^>]*\ssrc=")[^>]*>#i', '', $sanitized));

        $text = html_entity_decode(strip_tags($sanitized), ENT_QUOTES | ENT_HTML5);
        $hasContent = preg_replace('/[\s\x{00A0}]+/u', '', $text) !== ''
            || str_contains($sanitized, '<hr')
            || str_contains($sanitized, '<img');

        return $hasContent ? $sanitized : null;
    }

    /**
     * The editor is loaded from a separate file and needs more room than a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(self::config(self::ALLOWED_ELEMENTS));
    }

    private function fieldSanitizer(): HtmlSanitizer
    {
        $elements = self::ALLOWED_ELEMENTS;

        if ($this->allowsImages) {
            $elements['img'] = ['src', 'alt'];
        }

        foreach ($this->extraAttributes as $element => $attributes) {
            if (array_key_exists($element, $elements)) {
                $elements[$element] = array_values(array_unique([...$elements[$element], ...$attributes]));
            }
        }

        $key = md5((string) json_encode($elements));

        return self::$fieldSanitizers[$key] ??= new HtmlSanitizer(
            self::config($elements)->allowMediaSchemes(self::IMAGE_SCHEMES)->allowRelativeMedias(),
        );
    }

    /**
     * Every static element with its standard attributes, as the W3C Sanitizer API lists them, less what fullHtml() still removes.
     */
    private static function fullHtmlConfig(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->allowStaticElements()
            ->allowLinkSchemes(self::LINK_SCHEMES)
            ->allowRelativeLinks()
            ->allowMediaSchemes(self::IMAGE_SCHEMES)
            ->allowRelativeMedias()
            ->withMaxInputLength(-1);

        foreach (self::FULL_HTML_DROPPED_ATTRIBUTES as $attribute) {
            $config = $config->dropAttribute($attribute, '*');
        }

        foreach (self::FULL_HTML_DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }

    /**
     * @param  array<string, list<string>>  $elements
     */
    private static function config(array $elements): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(self::LINK_SCHEMES)
            ->allowRelativeLinks()
            ->withMaxInputLength(-1);

        foreach (self::UNWRAPPED_ELEMENTS as $element) {
            $config = $config->blockElement($element);
        }

        foreach ($elements as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return $config;
    }

    /**
     * Export plain text, with a line break after each block, such as a paragraph or list item.
     */
    public function exportValue(Model $record): ?string
    {
        $html = $this->inExportLocale($this->resolve($record));

        if (! is_string($html) || $html === '') {
            return null;
        }

        $text = (string) preg_replace('/<br\s*\/?>|<\/(?:p|div|h[1-6]|li|blockquote|pre|tr|figure|figcaption)>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace(['/[ \t]+\n/', '/\n{3,}/'], ["\n", "\n\n"], $text);

        return trim($text) === '' ? null : trim($text);
    }
}
