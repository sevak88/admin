<script setup lang="ts">
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
    <span v-if="mode === 'form'" class="relative inline-flex h-6 w-11">
        <input
            :id="inputId"
            type="checkbox"
            role="switch"
            :checked="Boolean(modelValue)"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            class="peer absolute inset-0 z-10 cursor-pointer opacity-0 disabled:cursor-not-allowed"
            @change="emit('update:modelValue', ($event.target as HTMLInputElement).checked)"
        />
        <span class="absolute inset-0 rounded-full bg-line transition-colors peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:opacity-60" />
        <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-surface shadow transition-transform peer-checked:translate-x-5" />
    </span>
    <span
        v-else
        class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 text-xs font-medium"
        :class="modelValue ? 'bg-success-soft text-success' : 'bg-raised text-muted'"
    >
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ modelValue ? t('yes') : t('no') }}
    </span>
</template>
