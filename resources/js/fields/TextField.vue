<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');
const inputValue = computed(() => (isEmpty.value ? '' : String(props.modelValue)));
</script>

<template>
    <input
        v-if="mode === 'form'"
        :id="inputId"
        type="text"
        :value="inputValue"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
:class="inputClasses"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
    />
    <span v-else :class="{ 'text-muted': isEmpty }">{{ isEmpty ? t('empty') : modelValue }}</span>
</template>
