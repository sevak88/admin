<script setup lang="ts">
import { computed } from 'vue';
import RepeaterItems from '@/components/RepeaterItems.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A list of items that each hold the sub-fields in `meta.fields`.
 *
 * It cannot be published with admin:publish, because it uses the internal RepeaterItems component.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, unknown>[] | null] }>();

const itemCount = computed(() => (Array.isArray(props.modelValue) ? props.modelValue.length : 0));
</script>

<template>
    <span v-if="mode === 'index'" :class="itemCount === 0 ? 'text-muted' : 'inline-flex rounded bg-accent-soft px-2 py-0.5 text-xs font-medium text-accent'">
        {{ itemCount === 0 ? t('empty') : t('repeater_item_count', { count: itemCount }) }}
    </span>
    <RepeaterItems
        v-else
        :field="field"
        :mode="mode"
        :model-value="modelValue"
        :input-id="inputId"
        :described-by="describedBy"
        :invalid="invalid"
        :locale="locale"
        :errors="errors"
        @update:model-value="emit('update:modelValue', $event)"
    />
</template>
