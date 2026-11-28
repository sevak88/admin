export interface CalendarDay {
    iso: string;
    day: number;
    isCurrentMonth: boolean;
}

const pad = (value: number): string => String(value).padStart(2, '0');

/**
 * Dates are always built from local parts. toISOString() converts to UTC,
 * which moves the date by a day in many timezones.
 */
export function toIsoDate(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function fromIsoDate(iso: string): Date {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day);
}

export function isIsoDate(value: unknown): value is string {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
}

export function todayIso(): string {
    return toIsoDate(new Date());
}

export function addDays(iso: string, days: number): string {
    const date = fromIsoDate(iso);

    return toIsoDate(new Date(date.getFullYear(), date.getMonth(), date.getDate() + days));
}

/**
 * Move by whole months, keeping the day where it exists, so January 31 becomes the end of February.
 */
export function addMonths(iso: string, months: number): string {
    const date = fromIsoDate(iso);
    const lastDay = new Date(date.getFullYear(), date.getMonth() + months + 1, 0).getDate();

    return toIsoDate(new Date(date.getFullYear(), date.getMonth() + months, Math.min(date.getDate(), lastDay)));
}

/**
 * Get the first day of the week for a locale, as a JavaScript weekday (0 is Sunday).
 */
export function firstDayOfWeek(locale: string): number {
    try {
        const intlLocale = new Intl.Locale(locale) as Intl.Locale & {
            getWeekInfo?: () => { firstDay: number };
            weekInfo?: { firstDay: number };
        };

        return ((intlLocale.getWeekInfo?.() ?? intlLocale.weekInfo)?.firstDay ?? 1) % 7;
    } catch {
        return 1;
    }
}

/**
 * Build a six-week grid, so the calendar keeps its height between months.
 */
export function monthGrid(iso: string, weekStart: number): CalendarDay[] {
    const date = fromIsoDate(iso);
    const year = date.getFullYear();
    const month = date.getMonth();
    const offset = (new Date(year, month, 1).getDay() - weekStart + 7) % 7;

    return Array.from({ length: 42 }, (_, index) => {
        const day = new Date(year, month, index + 1 - offset);

        return { iso: toIsoDate(day), day: day.getDate(), isCurrentMonth: day.getMonth() === month };
    });
}

export function weekdayNames(locale: string, weekStart: number): { short: string; long: string }[] {
    return Array.from({ length: 7 }, (_, index) => {
        const day = new Date(2024, 0, 7 + weekStart + index);

        return {
            short: new Intl.DateTimeFormat(locale, { weekday: 'short' }).format(day),
            long: new Intl.DateTimeFormat(locale, { weekday: 'long' }).format(day),
        };
    });
}
