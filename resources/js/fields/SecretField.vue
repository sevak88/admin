<script setup lang="ts">
import { computed } from 'vue';
import AppPasswordInput from '@/components/AppPasswordInput.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A value people replace but never read back. The server only says whether one is stored, through the label.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | { clear: true } | null] }>();

const isSet = computed(() => props.displayValue === t('secret_set'));
const isClearing = computed(() => typeof props.modelValue === 'object' && props.modelValue !== null && (props.modelValue as { clear?: unknown }).clear === true);
const inputValue = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));
const isClearable = computed(() => props.field.meta.clearable === true && isSet.value && !props.field.readonly);
</script>

<template>
    <div v-if="mode === 'form'">
        <p v-if="isClearing" class="flex flex-wrap items-center gap-2 rounded-md border border-line bg-danger-soft px-3 py-2 text-sm text-danger">
            {{ t('secret_will_clear') }}
            <button type="button" class="cursor-pointer font-medium underline underline-offset-2" @click="emit('update:modelValue', null)">
                {{ t('secret_keep') }}
            </button>
        </p>
        <template v-else>
            <AppPasswordInput
                :model-value="inputValue"
                :input-id="inputId"
                :described-by="describedBy"
                :invalid="invalid"
                :disabled="field.readonly"
                autocomplete="off"
                :placeholder="isSet ? t('secret_keep_current') : undefined"
                @update:model-value="emit('update:modelValue', $event || null)"
            />
            <button
                v-if="isClearable"
                type="button"
                class="mt-1.5 cursor-pointer text-xs font-medium text-muted underline-offset-2 hover:text-danger hover:underline"
                @click="emit('update:modelValue', { clear: true })"
            >
                {{ t('secret_clear') }}
            </button>
        </template>
    </div>
    <span v-else :class="isSet ? 'text-ink' : 'text-muted'">
        {{ displayValue ?? t('secret_not_set') }}
    </span>
</template>
