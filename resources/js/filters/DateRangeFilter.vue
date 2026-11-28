<script setup lang="ts">
import { computed } from 'vue';
import AppDatePicker from '@/components/AppDatePicker.vue';
import { t } from '@/lib/i18n';
import type { FilterProps, FilterValue } from '@/types';

const props = defineProps<FilterProps>();
const emit = defineEmits<{ 'update:modelValue': [value: FilterValue] }>();

const range = computed(() => (props.modelValue !== null && typeof props.modelValue === 'object' && !Array.isArray(props.modelValue) ? props.modelValue : {}));

function update(part: 'from' | 'to', value: string | null): void {
    const next = { ...range.value, [part]: value ?? '' };

    emit('update:modelValue', next.from || next.to ? next : null);
}
</script>

<template>
    <div class="flex items-center gap-1.5" role="group" :aria-label="filter.label">
        <AppDatePicker :model-value="range.from ?? null" :input-id="inputId" :placeholder="t('filter_from')" class="min-w-0 flex-1" @update:model-value="update('from', $event)" />
        <span class="flex-none text-muted" aria-hidden="true">–</span>
        <AppDatePicker :model-value="range.to ?? null" :input-id="`${inputId}-to`" :placeholder="t('filter_to')" class="min-w-0 flex-1" @update:model-value="update('to', $event)" />
    </div>
</template>
