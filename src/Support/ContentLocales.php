<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The languages record content is written in, from `admin.content_locales`.
 *
 * These are separate from `admin.locales`, which are the languages of the
 * admin interface. The first content locale is the main one: it is required
 * when a field is required, and shown wherever another language is empty.
 */
final class ContentLocales
{
    /**
     * Get every content locale, as locale => name.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        $locales = config('admin.content_locales');

        if (! is_array($locales) || $locales === []) {
            $appLocale = (string) config('app.locale');

            return [$appLocale => $appLocale];
        }

        $names = [];

        foreach ($locales as $locale => $name) {
            $names[(string) $locale] = (string) $name;
        }

        return $names;
    }

    /**
     * Get the locales only, in order.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function main(): string
    {
        return self::codes()[0];
    }

    /**
     * Get the locale lists and details show: the admin's interface language
     * when content is written in it, and the main locale otherwise.
     */
    public static function current(): string
    {
        $interfaceLocale = app()->getLocale();

        return in_array($interfaceLocale, self::codes(), true) ? $interfaceLocale : self::main();
    }

    /**
     * Get every stored translation of an attribute, keyed by locale.
     *
     * Reads models using spatie/laravel-translatable through getTranslations(),
     * attributes cast to an array, raw JSON strings, and plain values, which
     * are treated as the main locale's text so existing columns keep showing.
     *
     * @return array<string, mixed>
     */
    public static function stored(Model $record, string $attribute): array
    {
        if (method_exists($record, 'getTranslations') && self::usesTranslatableTrait($record, $attribute)) {
            /** @var array<string, mixed> */
            return $record->getTranslations($attribute);
        }

        $value = $record->getAttribute($attribute);

        if (is_string($value) && str_starts_with(ltrim($value), '{')) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }

        if (is_array($value)) {
            /** @var array<string, mixed> */
            return $value;
        }

        if (is_iterable($value)) {
            /** @var array<string, mixed> */
            return iterator_to_array($value);
        }

        return $value === null ? [] : [self::main() => $value];
    }

    /**
     * Get an attribute in one locale, falling back to the main locale when empty.
     */
    public static function translate(Model $record, string $attribute, ?string $locale = null): mixed
    {
        $translations = self::stored($record, $attribute);

        foreach ([$locale ?? self::current(), self::main()] as $candidate) {
            if (filled($translations[$candidate] ?? null)) {
                return $translations[$candidate];
            }
        }

        return null;
    }

    /**
     * Determine whether a model stores this attribute with spatie/laravel-translatable.
     */
    public static function usesTranslatableTrait(Model $record, string $attribute): bool
    {
        return method_exists($record, 'isTranslatableAttribute')
            && method_exists($record, 'getTranslations')
            && method_exists($record, 'setTranslations')
            && $record->isTranslatableAttribute($attribute);
    }
}
