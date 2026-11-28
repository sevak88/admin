/**
 * How a widget formats its numbers, as the PHP FormatsNumbers trait sends it in meta.
 */
export interface NumberFormat {
    format?: 'number' | 'currency' | 'percent';
    currency?: string | null;
    decimals?: number | null;
    prefix?: string | null;
    suffix?: string | null;
}

const locale = (): string | undefined => document.documentElement.lang || undefined;

/**
 * Format a number in the admin's language. A percentage is the value itself, so 25 shows as 25%.
 */
export function formatNumber(value: number, options: NumberFormat = {}): string {
    const { format = 'number', currency = null, decimals = null } = options;
    const digits = decimals === null ? {} : { minimumFractionDigits: decimals, maximumFractionDigits: decimals };

    let text: string;

    if (format === 'currency' && currency) {
        text = new Intl.NumberFormat(locale(), { style: 'currency', currency, ...digits }).format(value);
    } else if (format === 'percent') {
        text = new Intl.NumberFormat(locale(), { style: 'percent', maximumFractionDigits: 1, ...digits }).format(value / 100);
    } else {
        text = new Intl.NumberFormat(locale(), { maximumFractionDigits: 2, ...digits }).format(value);
    }

    return [options.prefix, text, options.suffix].filter(Boolean).join(' ');
}

const sizeFormatter = (unit: string): Intl.NumberFormat =>
    new Intl.NumberFormat(window.AdminConfig.locale, { style: 'unit', unit, unitDisplay: 'short', maximumFractionDigits: 1 });

/**
 * A file size in bytes as B, kB, MB or GB, in the admin's language.
 */
export function formatFileSize(size: number): string {
    if (size < 1024) {
        return sizeFormatter('byte').format(size);
    }

    if (size < 1024 * 1024) {
        return sizeFormatter('kilobyte').format(size / 1024);
    }

    return size < 1024 * 1024 * 1024 ? sizeFormatter('megabyte').format(size / 1024 / 1024) : sizeFormatter('gigabyte').format(size / 1024 / 1024 / 1024);
}
