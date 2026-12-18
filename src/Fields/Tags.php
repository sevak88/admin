<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A list of short texts people type themselves, stored as a JSON list.
 *
 * The column must be JSON, or the model needs an array cast. For a fixed set
 * of choices use Select::multiple(), and for records of their own BelongsToMany.
 */
class Tags extends Field
{
    public const MAX_LENGTH = 255;

    /** @var array<array-key, string>|Closure(): array<array-key, string> */
    private array|Closure $suggestions = [];

    private ?int $maxTags = null;

    /** @var array<int, mixed> */
    private array $tagRules = [];

    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->defaultValue = [];
    }

    public function component(): string
    {
        return 'tags';
    }

    /**
     * Offer tags while people type. Any other text is still accepted.
     *
     * @param  array<array-key, string>|Closure(): array<array-key, string>  $suggestions
     */
    public function suggestions(array|Closure $suggestions): static
    {
        $this->suggestions = $suggestions;

        return $this;
    }

    /**
     * Allow at most this many tags. The form stops taking more at the limit.
     */
    public function maxTags(int $maxTags): static
    {
        if ($maxTags < 1) {
            throw new InvalidArgumentException("The maximum number of tags must be at least 1, [{$maxTags}] given.");
        }

        $this->maxTags = $maxTags;

        return $this;
    }

    /**
     * Set rules for each tag, such as `alpha_dash`. rules() applies to the whole list.
     *
     * @param  array<int, mixed>  $tagRules
     */
    public function tagRules(array $tagRules): static
    {
        $this->tagRules = $tagRules;

        return $this;
    }

    public function meta(): array
    {
        $suggestions = $this->suggestions instanceof Closure ? ($this->suggestions)() : $this->suggestions;

        return [
            'suggestions' => array_values(array_unique($suggestions)),
            'max_tags' => $this->maxTags,
            'max_length' => self::MAX_LENGTH,
        ];
    }

    /**
     * A list in a JSON column cannot be ordered or matched.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public function resolve(Model $record): array
    {
        return $this->cleanTags($this->storedList(parent::resolve($record)));
    }

    /**
     * Store each tag once, ignoring case, in the order they were added.
     */
    public function fill(Model $record, mixed $value): void
    {
        $tags = [];

        foreach ($this->cleanTags(is_array($value) ? $value : []) as $tag) {
            $tags[mb_strtolower($tag)] ??= $tag;
        }

        $tags = array_values($tags);

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $tags : json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        return [
            ...parent::validationRules($context, $record),
            "{$this->attribute}.*" => ['required', 'string', 'max:'.self::MAX_LENGTH, ...$this->tagRules],
        ];
    }

    public function validationAttributes(): array
    {
        return [...parent::validationAttributes(), "{$this->attribute}.*" => $this->label];
    }

    protected function typeRules(): array
    {
        return ['array', 'list', ...($this->maxTags === null ? [] : ["max:{$this->maxTags}"])];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Export the tags joined by commas.
     */
    public function exportValue(Model $record): ?string
    {
        $tags = $this->resolve($record);

        return $tags === [] ? null : implode(', ', $tags);
    }

    /**
     * Keep text and numbers once each, trimmed, and drop anything else, such as stored objects.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private function cleanTags(array $values): array
    {
        $tags = array_map(
            fn (mixed $value): string => is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '',
            $values,
        );

        return array_values(array_unique(array_filter($tags, fn (string $tag): bool => $tag !== '')));
    }
}
