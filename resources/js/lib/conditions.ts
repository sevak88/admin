import { asTranslations, mainContentLocale } from '@/lib/content';
import type { FieldCondition, FieldDefinition } from '@/types';

type ConditionValue = string | number | boolean;

const NUMBER_PATTERN = /^\s*[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\s*$/;

/**
 * Compare exactly as `WebtopUs\Admin\Fields\Condition` does on the server, which tests the same definition when saving.
 */
function isNumber(value: unknown): boolean {
    return (typeof value === 'number' && Number.isFinite(value)) || (typeof value === 'string' && NUMBER_PATTERN.test(value));
}

function isTrue(value: unknown): boolean {
    return value === true || value === 1 || value === '1' || value === 'true' || value === 'on' || value === 'yes';
}

function isFilled(value: unknown): boolean {
    return value !== null && value !== undefined && value !== '' && value !== false && !(Array.isArray(value) && value.length === 0);
}

function matches(actual: unknown, expected: unknown): boolean {
    if (Array.isArray(actual)) {
        return actual.some((item) => !Array.isArray(item) && (item === null || typeof item !== 'object') && matches(item, expected));
    }

    if (typeof expected === 'boolean') {
        return isTrue(actual) === expected;
    }

    if (typeof actual === 'boolean') {
        return actual === isTrue(expected);
    }

    if (isNumber(actual) && isNumber(expected)) {
        return Number(actual) === Number(expected);
    }

    if (actual !== null && actual !== undefined && typeof actual === 'object') {
        return false;
    }

    return String(actual ?? '') === String(expected);
}

function passes(condition: FieldCondition, valueOf: (attribute: string) => unknown): boolean {
    if ('all' in condition) {
        return condition.all.every((part) => passes(part, valueOf));
    }

    if ('any' in condition) {
        return condition.any.some((part) => passes(part, valueOf));
    }

    if ('not' in condition) {
        return !passes(condition.not, valueOf);
    }

    const actual = valueOf(condition.attribute);
    const expected = condition.value;
    const options = Array.isArray(expected) ? (expected as ConditionValue[]) : [];

    switch (condition.operator) {
        case 'filled':
            return isFilled(actual);
        case 'blank':
            return !isFilled(actual);
        case 'equals':
            return matches(actual, expected);
        case 'not_equals':
            return !matches(actual, expected);
        case 'in':
            return options.some((option) => matches(actual, option));
        case 'not_in':
            return !options.some((option) => matches(actual, option));
        case 'greater_than':
            return isNumber(actual) && isNumber(expected) && Number(actual) > Number(expected);
        case 'less_than':
            return isNumber(actual) && isNumber(expected) && Number(actual) < Number(expected);
        default:
            return false;
    }
}

/**
 * The attributes of fields whose `show_when` condition fails for these values.
 *
 * A field hidden by its own condition reads as empty in the conditions of others, so a chain never depends on a value nobody sees.
 * A translatable field is compared by its main language.
 */
export function hiddenAttributes(fields: readonly FieldDefinition[], values: Readonly<Record<string, unknown>>): Set<string> {
    return testConditions(fields, values).hidden;
}

/**
 * The hidden fields, and a test for the conditions of anything else on the form, such as a section or a note.
 */
export function testConditions(
    fields: readonly FieldDefinition[],
    values: Readonly<Record<string, unknown>>,
): { hidden: Set<string>; passes: (condition: FieldCondition) => boolean } {
    const byAttribute = new Map(fields.map((field) => [field.attribute, field]));
    const shown = new Map<string, boolean>();


    /** A hidden field reads as empty, as on the server. */
    const valueOf = (attribute: string): unknown => {
        const source = byAttribute.get(attribute);

        if (!source || !isShown(source)) {
            return null;
        }

        const value = values[attribute];

        return source.translatable ? (asTranslations(value)[mainContentLocale()] ?? null) : value;
    };

    const isShown = (field: FieldDefinition): boolean => {
        const known = shown.get(field.attribute);

        if (known !== undefined) {
            return known;
        }

        // The server refuses circular conditions, so this only guards against a bad definition.
        shown.set(field.attribute, true);

        const result = !field.show_when || passes(field.show_when, valueOf);

        shown.set(field.attribute, result);

        return result;
    };

    return {
        hidden: new Set(fields.filter((field) => !isShown(field)).map((field) => field.attribute)),
        passes: (condition) => passes(condition, valueOf),
    };
}
