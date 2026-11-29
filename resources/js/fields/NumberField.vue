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

const prefix = computed(() => (props.field.meta.prefix as string | null | undefined) ?? '');
const suffix = computed(() => (props.field.meta.suffix as string | null | undefined) ?? '');
/** The affixes are read after the help text or the error. */
const descriptionIds = computed(
    () =>
        [props.describedBy, prefix.value ? `${props.inputId}-prefix` : null, suffix.value ? `${props.inputId}-suffix` : null].filter(Boolean).join(' ') ||
        undefined,
);
const affixClasses = 'flex flex-none items-center border border-line bg-raised px-3 text-sm whitespace-nowrap text-muted';
</script>

<template>
    <div v-if="mode === 'form'" class="flex">
        <span v-if="prefix" :id="`${inputId}-prefix`" :class="[affixClasses, 'rounded-l-md border-r-0']" data-field-prefix>{{ prefix.trim() }}</span>
        <input
            :id="inputId"
            type="number"
            :value="isEmpty ? '' : String(modelValue)"
            :min="field.meta.min as number | undefined"
            :max="field.meta.max as number | undefined"
            :step="(field.meta.step as number | null) ?? 'any'"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="descriptionIds"
            :class="[inputClasses, { 'rounded-l-none': prefix, 'rounded-r-none': suffix }]"
            @input="onInput"
        />
        <span v-if="suffix" :id="`${inputId}-suffix`" :class="[affixClasses, 'rounded-r-md border-l-0']" data-field-suffix>{{ suffix.trim() }}</span>
    </div>
    <span v-else :class="{ 'text-muted': isEmpty }">{{ isEmpty ? t('empty') : `${prefix}${modelValue}${suffix}` }}</span>
</template>
