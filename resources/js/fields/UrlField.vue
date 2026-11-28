<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const address = computed(() => (typeof props.modelValue === 'string' && props.modelValue !== '' ? props.modelValue : null));

/**
 * Only http and https values become links, so a stored javascript: URL is shown as text and never runs.
 */
const isLinkable = computed(() => address.value !== null && /^https?:\/\//i.test(address.value));

/** The address without its scheme, which the list has no room for. */
const shortAddress = computed(() => (address.value ?? '').replace(/^https?:\/\//i, '').replace(/\/$/, ''));
</script>

<template>
    <input
        v-if="mode === 'form'"
        :id="inputId"
        type="url"
        inputmode="url"
        autocomplete="off"
        autocapitalize="off"
        spellcheck="false"
        placeholder="https://"
        :value="address ?? ''"
        :disabled="field.readonly"
        :aria-invalid="invalid || undefined"
        :aria-describedby="describedBy"
        :class="inputClasses"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
    />
    <span v-else-if="address === null" class="text-muted">{{ t('empty') }}</span>
    <a
        v-else-if="isLinkable"
        :href="address"
        target="_blank"
        rel="noopener noreferrer"
        class="break-all text-accent hover:underline"
        :title="address"
    >
        {{ mode === 'index' ? shortAddress : address }}<span class="sr-only"> {{ t('opens_in_new_tab') }}</span>
    </a>
    <span v-else class="break-all">{{ address }}</span>
</template>
