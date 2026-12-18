<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * Has the same public methods as spatie/laravel-translatable's HasTranslations,
 * so compatibility is tested without adding that package.
 */
class SpatieArticle extends Model
{
    /** @var list<string> */
    public array $translatable = ['title'];

    public function isTranslatableAttribute(string $key): bool
    {
        return in_array($key, $this->translatable, true);
    }

    /**
     * Like the trait, getting the attribute returns the current locale only.
     */
    public function getAttribute($key): mixed
    {
        if ($this->isTranslatableAttribute($key)) {
            return $this->getTranslations($key)[app()->getLocale()] ?? null;
        }

        return parent::getAttribute($key);
    }

    /**
     * @return array<string, mixed>
     */
    public function getTranslations(string $key): array
    {
        $translations = json_decode($this->getAttributes()[$key] ?? '[]', true) ?: [];

        return array_filter($translations, fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $translations
     */
    public function setTranslations(string $key, array $translations): static
    {
        $this->attributes[$key] = json_encode([...$this->getTranslations($key), ...$translations]);

        return $this;
    }
}
