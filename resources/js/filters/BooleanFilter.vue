<script setup lang="ts">
import { computed } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import type { FilterProps, FilterValue } from '@/types';

const props = defineProps<FilterProps>();
const emit = defineEmits<{ 'update:modelValue': [value: FilterValue] }>();

const options = [
    { value: '1', label: t('yes') },
    { value: '0', label: t('no') },
];

/** The server accepts `true` and `false` too, so a hand-written URL still shows its choice. */
const selected = computed(() => {
    if (props.modelValue === '1' || props.modelValue === 'true') {
        return '1';
    }

    return props.modelValue === '0' || props.modelValue === 'false' ? '0' : null;
});
</script>

<template>
    <AppSelect
        :model-value="selected"
        :options="options"
        :input-id="inputId"
        :aria-label="filter.label"
        :placeholder="t('filter_any')"
        @update:model-value="emit('update:modelValue', $event === null || Array.isArray($event) ? null : String($event))"
    />
</template>
