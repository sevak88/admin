import type { Component } from 'vue';
import BelongsToFilter from '@/filters/BelongsToFilter.vue';
import BooleanFilter from '@/filters/BooleanFilter.vue';
import DateRangeFilter from '@/filters/DateRangeFilter.vue';
import NumberRangeFilter from '@/filters/NumberRangeFilter.vue';
import SelectFilter from '@/filters/SelectFilter.vue';

const filters = new Map<string, Component>();

/**
 * Register the Vue component that renders a filter's control. Registering a core name replaces it.
 */
export function registerFilter(name: string, component: Component): void {
    filters.set(name, component);
}

/**
 * Unknown components resolve to null, so the list can show a notice instead of a broken control.
 */
export function resolveFilter(name: string): Component | null {
    return filters.get(name) ?? null;
}

registerFilter('select', SelectFilter);
registerFilter('boolean', BooleanFilter);
registerFilter('date-range', DateRangeFilter);
registerFilter('number-range', NumberRangeFilter);
registerFilter('belongs-to', BelongsToFilter);
