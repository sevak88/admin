<script setup lang="ts">
import { computed } from 'vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const hasValue = computed(() => typeof props.modelValue === 'string' && props.modelValue !== '');
const isHexColor = computed(() => hasValue.value && /^#[0-9a-f]{6}$/i.test(String(props.modelValue)));
</script>

<template>
    <div v-if="mode === 'form'" class="flex items-center gap-2">
        <input
            :id="inputId"
            type="color"
            :value="isHexColor ? String(modelValue) : '#000000'"
            :disabled="field.readonly"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            class="h-9 w-10 flex-none cursor-pointer rounded border border-line bg-surface"
            @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        />
        <input
            type="text"
            :value="hasValue ? String(modelValue) : ''"
            :disabled="field.readonly"
            :aria-label="field.label"
            :class="inputClasses"
            @input="emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
        />
    </div>
    <span v-else-if="hasValue" class="inline-flex items-center gap-2">
        <span
            v-if="isHexColor"
            data-color-swatch
            class="size-4 rounded border border-line"
            :style="{ backgroundColor: String(modelValue) }"
            aria-hidden="true"
        />
        {{ modelValue }}
    </span>
    <span v-else class="text-muted">{{ t('empty') }}</span>
</template>
