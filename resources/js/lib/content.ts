import type { FieldDefinition } from '@/types';

export type Translations = Record<string, unknown>;

/**
 * Get the languages record content is written in, as locale => name.
 */
export function contentLocales(): Record<string, string> {
    return window.AdminConfig.contentLocales;
}

export function mainContentLocale(): string {
    return window.AdminConfig.mainContentLocale;
}

/**
 * Get the content language lists show: the interface language when it is a content locale, or the main one.
 */
export function currentContentLocale(): string {
    return window.AdminConfig.contentLocale;
}

export function isFilled(value: unknown): boolean {
    return value !== null && value !== undefined && value !== '';
}

/**
 * Get the value a list or summary shows: the current content language,
 * or the main language when that one is empty.
 */
export function displayedValue(field: FieldDefinition, value: unknown): unknown {
    if (!field.translatable) {
        return value;
    }

    const translations = asTranslations(value);

    for (const locale of [currentContentLocale(), mainContentLocale()]) {
        if (isFilled(translations[locale])) {
            return translations[locale];
        }
    }

    return null;
}

/**
 * Get a map with every content locale, starting the main language at a field's default.
 */
export function emptyTranslations(defaultValue: unknown): Translations {
    const translations: Translations = {};

    for (const locale of Object.keys(contentLocales())) {
        translations[locale] = null;
    }

    if (defaultValue !== null && typeof defaultValue === 'object') {
        return { ...translations, ...(defaultValue as Translations) };
    }

    translations[mainContentLocale()] = defaultValue ?? null;

    return translations;
}

export function asTranslations(value: unknown): Translations {
    return value !== null && typeof value === 'object' ? (value as Translations) : {};
}
