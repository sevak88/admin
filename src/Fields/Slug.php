<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\ContentLocales;

class Slug extends Field
{
    /** Lowercase letters and digits in groups joined by single hyphens, as Str::slug() makes them. */
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** How many numbered suffixes generate() tries before giving up on a unique slug. */
    private const MAX_SUFFIX = 100;

    private ?string $sourceAttribute = null;

    private bool $isUnique = false;

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    public function component(): string
    {
        return 'slug';
    }

    /**
     * Fill the slug from another field while creating, until someone edits it.
     */
    public function from(string $sourceAttribute): static
    {
        $this->sourceAttribute = $sourceAttribute;

        return $this;
    }

    /**
     * Require a slug no other record uses, and suggest a free one, such as `my-title-2`.
     *
     * @throws LogicException When the field is translatable, because the column holds a JSON map.
     */
    public function unique(bool $isUnique = true): static
    {
        if ($isUnique && $this->isTranslatable()) {
            throw new LogicException('A translatable slug cannot be unique, because the column holds every locale.');
        }

        $this->isUnique = $isUnique;

        return $this;
    }

    public function translatable(bool $isTranslatable = true): static
    {
        if ($isTranslatable && $this->isUnique) {
            throw new LogicException('A unique slug cannot be translatable, because the column holds every locale.');
        }

        return parent::translatable($isTranslatable);
    }

    public function isUnique(): bool
    {
        return $this->isUnique;
    }

    public function meta(): array
    {
        return ['from' => $this->sourceAttribute, 'main_locale' => ContentLocales::main()];
    }

    protected function typeRules(): array
    {
        return ['string', 'regex:'.self::PATTERN];
    }

    /**
     * Add the unique rule, ignoring the record being edited.
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        $rules = parent::rulesFor($context, $record);

        if (! $this->isUnique || $this->modelClass === null) {
            return $rules;
        }

        $model = new $this->modelClass;

        return [...$rules, Rule::unique($model->getTable(), $this->attribute)->ignore($record)];
    }

    /**
     * Turn text into a slug with Str::slug(), adding `-2`, `-3` and so on when the slug must be unique and is taken.
     */
    public function generate(string $text, ?Model $record = null): string
    {
        $slug = Str::slug($text);

        if ($slug === '' || ! $this->isUnique || $this->modelClass === null) {
            return $slug;
        }

        for ($suffix = 1; $suffix <= self::MAX_SUFFIX; $suffix++) {
            $candidate = $suffix === 1 ? $slug : "{$slug}-{$suffix}";

            if (! $this->isTaken($candidate, $record)) {
                return $candidate;
            }
        }

        return $slug;
    }

    /**
     * Remember the model, so the unique rule and suggestions know the table.
     *
     * @internal
     */
    public function forResource(AdminResource $resource): static
    {
        $this->modelClass = $resource::model();

        return $this;
    }

    /**
     * Check the table directly, as the unique rule does, so scoped-out records still count.
     */
    private function isTaken(string $slug, ?Model $record): bool
    {
        /** @var Model $model */
        $model = new $this->modelClass;

        return $model->newQueryWithoutScopes()
            ->where($this->attribute, $slug)
            ->when($record !== null, fn ($query) => $query->whereKeyNot($record?->getKey()))
            ->exists();
    }

    /**
     * Suggestions and the unique rule are keyed by the resource's own attribute.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * A copy starts with a free slug, such as `my-title-2` for `my-title`, in every language of a translatable slug.
     */
    public function duplicateValue(Model $record): mixed
    {
        $slug = $this->resolve($record);

        if (is_array($slug)) {
            return array_map(fn (mixed $translation): mixed => is_string($translation) && $translation !== '' ? $this->freeCopy($translation) : $translation, $slug);
        }

        return is_string($slug) && $slug !== '' ? $this->freeCopy($slug) : $slug;
    }

    /**
     * Drop a number a slug already ends with, so a copy of `my-title-2` becomes `my-title-3`, not `my-title-2-2`.
     */
    private function freeCopy(string $slug): string
    {
        $base = (string) preg_replace('/-\d+$/', '', $slug);

        return $this->isUnique ? $this->generate($base === '' ? $slug : $base) : $slug;
    }
}
