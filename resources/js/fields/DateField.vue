<script setup lang="ts">
import { computed } from 'vue';
import AppDatePicker from '@/components/AppDatePicker.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const includesTime = computed(() => props.field.component === 'datetime');
const inputValue = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));

/**
 * Dates are built from their parts, because parsing "2026-11-02" as UTC can show the previous day.
 */
const formattedValue = computed(() => {
    if (!inputValue.value) {
        return null;
    }

    const locale = document.documentElement.lang || undefined;

    if (includesTime.value) {
        return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(inputValue.value));
    }

    const [year, month, day] = inputValue.value.split('-').map(Number);

    return new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(new Date(year, month - 1, day));
});
</script>

<template>
    <AppDatePicker
        v-if="mode === 'form'"
        :model-value="modelValue"
        :with-time="includesTime"
        :input-id="inputId"
        :described-by="describedBy"
        :disabled="field.readonly"
        :invalid="invalid"
        @update:model-value="emit('update:modelValue', $event)"
    />
    <span v-else :class="{ 'text-muted': !formattedValue }">{{ formattedValue ?? t('empty') }}</span>
</template>
