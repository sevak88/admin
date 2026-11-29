<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AppDatePicker from '@/components/AppDatePicker.vue';
import AppDateRangePicker from '@/components/AppDateRangePicker.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A first and a last date as {start, end}, or null when both are empty. Days share one calendar, and times have a picker each.
 *
 * It cannot be published with admin:publish, because it uses the internal AppDateRangePicker component.
 */
interface DateRange {
    start: string | null;
    end: string | null;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: DateRange | null] }>();

const locale = document.documentElement.lang || undefined;
const withTime = computed(() => props.field.meta.with_time === true);
const limit = (name: 'min' | 'max'): string | null => (props.field.meta[name] as string | null | undefined) ?? null;

/** A working copy, because props only change when the form re-renders, so two changes in one tick would lose the first. */
const range = ref<DateRange>({ start: null, end: null });

watch(
    () => props.modelValue,
    (value) => {
        const given = value !== null && typeof value === 'object' ? (value as Partial<DateRange>) : {};

        range.value = { start: given.start ?? null, end: given.end ?? null };
    },
    { immediate: true },
);

function change(start: string | null, end: string | null): void {
    range.value = { start, end };
    emit('update:modelValue', start === null && end === null ? null : range.value);
}

/** Dates are built from their parts, because parsing "2026-11-02" as UTC can show the previous day. */
function format(value: string): string {
    const [date, time] = value.split('T');
    const [year, month, day] = date.split('-').map(Number);

    if (!time) {
        return new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(new Date(year, month - 1, day));
    }

    const [hours, minutes] = time.split(':').map(Number);

    return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(year, month - 1, day, hours, minutes));
}

const shownValue = computed(() => {
    const { start, end } = range.value;

    if (start && end) {
        return `${format(start)} – ${format(end)}`;
    }

    return start ? t('date_range_from', { date: format(start) }) : end ? t('date_range_until', { date: format(end) }) : null;
});
</script>

<template>
    <div v-if="mode === 'form'" class="max-w-md">
        <div v-if="withTime" class="grid gap-3 sm:grid-cols-2">
            <div>
                <p class="mb-1 text-xs text-muted" aria-hidden="true">{{ t('date_range_start') }}</p>
                <AppDatePicker :model-value="range.start" with-time :input-id="inputId" :described-by="describedBy" :disabled="field.readonly" :invalid="invalid || Boolean(errors?.start)" @update:model-value="change($event, range.end)" />
            </div>
            <div role="group" :aria-label="t('date_range_end')">
                <p class="mb-1 text-xs text-muted" aria-hidden="true">{{ t('date_range_end') }}</p>
                <AppDatePicker :model-value="range.end" with-time :input-id="`${inputId}.end`" :described-by="describedBy" :disabled="field.readonly" :invalid="invalid || Boolean(errors?.end)" @update:model-value="change(range.start, $event)" />
            </div>
        </div>
        <AppDateRangePicker
            v-else
            :start="range.start"
            :end="range.end"
            :open-ended="field.meta.open_ended === true"
            :min="limit('min')"
            :max="limit('max')"
            :input-id="inputId"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            @change="change"
        />
    </div>
    <span v-else :class="{ 'text-muted': !shownValue }">{{ shownValue ?? t('empty') }}</span>
</template>
