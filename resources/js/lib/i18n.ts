/**
 * Translate a key from lang/{locale}/ui.php.
 *
 * Placeholders are replaced in one pass, so a value containing ":name" stays literal.
 */
export function t(key: string, replacements: Record<string, string | number | null> = {}): string {
    const message = window.AdminConfig.translations[key] ?? key;

    return message.replace(/:(\w+)/g, (placeholder, name: string) =>
        name in replacements ? String(replacements[name] ?? '') : placeholder,
    );
}
