<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FilterProps, FilterValue } from '@/types';

const props = defineProps<FilterProps>();
const emit = defineEmits<{ 'update:modelValue': [value: FilterValue] }>();

const range = computed(() => (props.modelValue !== null && typeof props.modelValue === 'object' && !Array.isArray(props.modelValue) ? props.modelValue : {}));
const step = computed(() => (typeof props.filter.meta.step === 'number' ? props.filter.meta.step : 'any'));

/**
 * Applied on change, not on every key, so typing 100 does not load the list for 1 and 10 first.
 */
function update(part: 'min' | 'max', event: Event): void {
    const next = { ...range.value, [part]: (event.target as HTMLInputElement).value.trim() };

    emit('update:modelValue', next.min || next.max ? next : null);
}
</script>

<template>
    <div class="flex items-center gap-1.5" role="group" :aria-label="filter.label">
        <input
            :id="inputId"
            type="number"
            inputmode="decimal"
            :step="step"
            :value="range.min ?? ''"
            :placeholder="t('filter_min')"
            :aria-label="`${filter.label}, ${t('filter_min')}`"
            :class="[inputClasses, 'min-w-0 flex-1']"
            @change="update('min', $event)"
        />
        <span class="flex-none text-muted" aria-hidden="true">–</span>
        <input
            :id="`${inputId}-max`"
            type="number"
            inputmode="decimal"
            :step="step"
            :value="range.max ?? ''"
            :placeholder="t('filter_max')"
            :aria-label="`${filter.label}, ${t('filter_max')}`"
            :class="[inputClasses, 'min-w-0 flex-1']"
            @change="update('max', $event)"
        />
    </div>
</template>
