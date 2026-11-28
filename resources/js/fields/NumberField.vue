<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');

function onInput(event: Event): void {
    const { value } = event.target as HTMLInputElement;

    emit('update:modelValue', value === '' ? null : Number(value));
}
</script>

<template>
    <input
        v-if="mode === 'form'"
        :id="inputId"
        type="number"
        :value="isEmpty ? '' : String(modelValue)"
        :min="field.meta.min as number | undefined"
        :max="field.meta.max as number | undefined"
        :step="(field.meta.step as number | null) ?? 'any'"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
        :class="inputClasses"
        @input="onInput"
    />
    <span v-else :class="{ 'text-muted': isEmpty }">{{ isEmpty ? t('empty') : modelValue }}</span>
</template>
