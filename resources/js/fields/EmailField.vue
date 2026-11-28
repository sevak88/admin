<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const address = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null));
</script>

<template>
    <input
        v-if="mode === 'form'"
        :id="inputId"
        type="email"
        inputmode="email"
        autocomplete="off"
        autocapitalize="off"
        spellcheck="false"
        :value="address ?? ''"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
        :class="inputClasses"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
    />
    <span v-else-if="address === null" class="text-muted">{{ t('empty') }}</span>
    <a v-else :href="`mailto:${address}`" class="break-all text-accent hover:underline">{{ address }}</a>
</template>
