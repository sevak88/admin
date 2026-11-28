<script setup lang="ts">
import { computed } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import type { FilterProps, FilterValue } from '@/types';

const props = defineProps<FilterProps>();
const emit = defineEmits<{ 'update:modelValue': [value: FilterValue] }>();

const isMultiple = computed(() => props.filter.meta.multiple === true);

/** Values are strings, because the URL holds them as text, even for an enum backed by integers. */
const options = computed(() =>
    ((props.filter.meta.options ?? []) as { value: string | number; label: string }[]).map((option) => ({ value: String(option.value), label: option.label })),
);

const selected = computed(() => {
    if (isMultiple.value) {
        return Array.isArray(props.modelValue) ? props.modelValue : [];
    }

    return typeof props.modelValue === 'string' ? props.modelValue : null;
});

function onChange(value: string | number | null | (string | number)[]): void {
    if (Array.isArray(value)) {
        emit('update:modelValue', value.map(String));

        return;
    }

    emit('update:modelValue', value === null ? null : String(value));
}
</script>

<template>
    <AppSelect
        :model-value="selected"
        :options="options"
        :multiple="isMultiple"
        :input-id="inputId"
        :aria-label="filter.label"
        :placeholder="t('filter_any')"
        @update:model-value="onChange"
    />
</template>
