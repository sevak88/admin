import type { LocationQuery, LocationQueryRaw } from 'vue-router';
import type { FilterValue } from '@/types';

const FILTER_KEY = /^filters\[([a-z0-9_]+)\](?:\[([a-z0-9_]*)\])?$/;

/**
 * Read filter values from the list's URL, where they are kept as `filters[status]=live`,
 * `filters[tags][]=a` and `filters[price][min]=10`, the shape Laravel reads as nested input.
 *
 * A key present with an empty value is kept as null, because it switches a default off.
 */
export function readFilters(query: LocationQuery): Record<string, FilterValue> {
    const values: Record<string, FilterValue> = {};

    for (const [name, raw] of Object.entries(query)) {
        const match = FILTER_KEY.exec(name);

        if (!match) {
            continue;
        }

        const [, key, part] = match;
        const list = (Array.isArray(raw) ? raw : [raw]).filter((item): item is string => typeof item === 'string');

        if (part === undefined) {
            values[key] = list[0] === undefined || list[0] === '' ? null : list[0];
        } else if (part === '') {
            values[key] = list.filter((item) => item !== '');
        } else {
            const parts = values[key] !== null && typeof values[key] === 'object' && !Array.isArray(values[key]) ? (values[key] as Record<string, string>) : {};

            values[key] = { ...parts, [part]: list[0] ?? '' };
        }
    }

    return values;
}

export function isFilterActive(value: FilterValue | undefined): boolean {
    if (value === null || value === undefined) {
        return false;
    }

    if (Array.isArray(value)) {
        return value.length > 0;
    }

    if (typeof value === 'object') {
        return Object.values(value).some((part) => part !== '');
    }

    return value !== '';
}

/**
 * Write one filter into a URL query, replacing its old keys.
 *
 * An empty value keeps an empty key when `keepsEmpty` is true, so a filter with a default stays off.
 */
export function withFilter(query: LocationQuery, key: string, value: FilterValue, keepsEmpty = true): LocationQueryRaw {
    const next: LocationQueryRaw = Object.fromEntries(Object.entries(query).filter(([name]) => FILTER_KEY.exec(name)?.[1] !== key));

    if (!keepsEmpty && !isFilterActive(value)) {
        return next;
    }

    if (Array.isArray(value)) {
        if (value.length > 0) {
            next[`filters[${key}][]`] = value;
        } else {
            next[`filters[${key}]`] = '';
        }
    } else if (value !== null && typeof value === 'object') {
        const parts = Object.entries(value).filter(([, part]) => part !== '');

        if (parts.length === 0) {
            next[`filters[${key}]`] = '';
        }

        for (const [part, partValue] of parts) {
            next[`filters[${key}][${part}]`] = partValue;
        }
    } else {
        next[`filters[${key}]`] = value ?? '';
    }

    return next;
}

/**
 * Remove every filter key, so the list shows all records, defaults included.
 */
export function withoutFilters(query: LocationQuery): LocationQueryRaw {
    return Object.fromEntries(Object.entries(query).filter(([name]) => !FILTER_KEY.test(name)));
}

/**
 * Copy the filter keys of the URL into an API query.
 */
export function appendFilters(query: LocationQuery, params: URLSearchParams): void {
    for (const [name, raw] of Object.entries(query)) {
        if (!FILTER_KEY.test(name)) {
            continue;
        }

        for (const item of Array.isArray(raw) ? raw : [raw]) {
            if (typeof item === 'string') {
                params.append(name, item);
            }
        }
    }
}

/**
 * Turn a value from the list response, or a definition's default, into the URL shape a control edits.
 */
export function toFilterValue(value: unknown): FilterValue {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (Array.isArray(value)) {
        return value.map(String);
    }

    if (typeof value === 'object') {
        return Object.fromEntries(Object.entries(value as Record<string, unknown>).map(([part, partValue]) => [part, partValue === null || partValue === undefined ? '' : String(partValue)]));
    }

    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }

    return String(value);
}
