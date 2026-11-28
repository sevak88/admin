<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');
</script>

<template>
    <textarea
        v-if="mode === 'form'"
        :id="inputId"
        :value="isEmpty ? '' : String(modelValue)"
        :rows="Number(field.meta.rows ?? 5)"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
        :class="inputClasses"
        @input="emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
    />
    <span v-else :class="{ 'text-muted': isEmpty, 'whitespace-pre-wrap': mode === 'detail' }">{{ isEmpty ? t('empty') : modelValue }}</span>
</template>
