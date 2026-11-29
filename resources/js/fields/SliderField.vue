<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A range input with its value beside it. A range always has a position, so an empty value rests at the start and shows a dash.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: number | null] }>();

const min = computed(() => Number(props.field.meta.min ?? 0));
const max = computed(() => Number(props.field.meta.max ?? 100));
const step = computed(() => Number(props.field.meta.step ?? 1));
const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');
const shownValue = computed(() => (isEmpty.value ? t('empty') : `${props.field.meta.prefix ?? ''}${props.modelValue}${props.field.meta.suffix ?? ''}`));
</script>

<template>
    <div v-if="mode === 'form'" class="flex min-h-9 items-center gap-3">
        <input
            :id="inputId"
            type="range"
            :min="min"
            :max="max"
            :step="step"
            :value="isEmpty ? min : Number(modelValue)"
            :disabled="field.readonly"
            :aria-valuetext="shownValue"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            class="min-w-0 flex-1 cursor-pointer accent-accent disabled:cursor-not-allowed disabled:opacity-60"
            @input="emit('update:modelValue', Number(($event.target as HTMLInputElement).value))"
        />
        <span class="min-w-12 text-right text-sm tabular-nums" :class="isEmpty ? 'text-muted' : 'font-medium text-ink'" aria-hidden="true" data-slider-value>{{ shownValue }}</span>
        <button
            v-if="!isEmpty && !field.readonly"
            type="button"
            class="rounded-md px-1.5 py-0.5 text-xs font-medium text-muted hover:bg-raised hover:text-ink"
            data-slider-clear
            @click="emit('update:modelValue', null)"
        >
            {{ t('clear') }}
        </button>
    </div>
    <span v-else class="tabular-nums" :class="{ 'text-muted': isEmpty }">{{ shownValue }}</span>
</template>
