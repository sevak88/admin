<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const number = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null));
/** The digits to dial, with any extension after a comma, which phones dial after a pause. */
const dialled = computed(() => {
    const [main, extension] = (number.value ?? '').split(/x|ext/i);

    return `tel:${main.replace(/[^\d+]/g, '')}${extension ? `,${extension.replace(/\D/g, '')}` : ''}`;
});
</script>

<template>
    <input
        v-if="mode === 'form'"
        :id="inputId"
        type="tel"
        inputmode="tel"
        autocomplete="off"
        :value="number ?? ''"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
        :class="inputClasses"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
    />
    <span v-else-if="number === null" class="text-muted">{{ t('empty') }}</span>
    <a v-else :href="dialled" class="whitespace-nowrap text-accent hover:underline">{{ number }}</a>
</template>
