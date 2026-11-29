<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A month and a year as two selects, because Firefox and Safari have no month input. Choosing one fills in
 * the other, so the value is always a whole month. The limits narrow the choices, and the server checks them again.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const YEARS_BACK = 100;
const YEARS_AHEAD = 10;

const locale = document.documentElement.lang || undefined;
const today = new Date();
const pad = (value: number): string => String(value).padStart(2, '0');

const currentMonth = `${today.getFullYear()}-${pad(today.getMonth() + 1)}`;
const min = computed(() => (props.field.meta.min as string | null | undefined) ?? null);
const max = computed(() => (props.field.meta.max as string | null | undefined) ?? null);
const isMonth = (value: unknown): value is string => typeof value === 'string' && /^\d{4}-\d{2}$/.test(value);

/** Held locally, so choosing the month and the year in quick succession cannot lose either. */
const month = ref<string | null>(null);

watch(
    () => props.modelValue,
    (value) => {
        month.value = isMonth(value) ? value : null;
    },
    { immediate: true },
);

const yearOptions = computed(() => {
    const chosenYear = month.value ? Number(month.value.slice(0, 4)) : today.getFullYear();
    const minYear = min.value ? Number(min.value.slice(0, 4)) : today.getFullYear() - YEARS_BACK;
    const maxYear = max.value ? Number(max.value.slice(0, 4)) : today.getFullYear() + YEARS_AHEAD;
    const firstYear = month.value ? Math.min(minYear, chosenYear) : minYear;
    const lastYear = month.value ? Math.max(maxYear, chosenYear) : Math.max(maxYear, firstYear);

    return Array.from({ length: lastYear - firstYear + 1 }, (_, index) => ({ value: String(lastYear - index), label: String(lastYear - index) }));
});

const monthOptions = computed(() =>
    Array.from({ length: 12 }, (_, index) => ({
        value: pad(index + 1),
        label: new Intl.DateTimeFormat(locale, { month: 'long' }).format(new Date(2024, index, 1)),
    })),
);

const shownValue = computed(() => {
    if (!month.value) {
        return null;
    }

    const [year, monthNumber] = month.value.split('-').map(Number);

    return new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(year, monthNumber - 1, 1));
});

/** A combination outside the limits moves to the nearest month allowed. */
function withinLimits(value: string): string {
    if (min.value && value < min.value) {
        return min.value;
    }

    return max.value && value > max.value ? max.value : value;
}

function choose(part: 'year' | 'month', value: unknown): void {
    if (value === null) {
        month.value = null;
    } else {
        const [year, monthNumber] = (month.value ?? currentMonth).split('-');

        month.value = withinLimits(part === 'year' ? `${value}-${monthNumber}` : `${year}-${value}`);
    }

    emit('update:modelValue', month.value);
}
</script>

<template>
    <div v-if="mode === 'form'" class="grid max-w-md grid-cols-[minmax(0,3fr)_minmax(0,2fr)] gap-2">
        <AppSelect
            :model-value="month?.slice(5) ?? null"
            :options="monthOptions"
            :input-id="inputId"
            :placeholder="t('month')"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            @update:model-value="choose('month', $event)"
        />
        <AppSelect
            :model-value="month?.slice(0, 4) ?? null"
            :options="yearOptions"
            :placeholder="t('year')"
            :aria-label="`${field.label}, ${t('year')}`"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            @update:model-value="choose('year', $event)"
        />
    </div>
    <span v-else class="first-letter:uppercase" :class="{ 'text-muted': !shownValue }">{{ shownValue ?? t('empty') }}</span>
</template>
