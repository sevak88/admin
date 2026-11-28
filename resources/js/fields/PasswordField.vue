<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppPasswordInput from '@/components/AppPasswordInput.vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const route = useRoute();

const inputValue = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));
const generatorLength = computed(() => {
    const generator = props.field.meta.generator as { length?: number } | null | undefined;

    return generator?.length ?? null;
});

/** The server never sends the password, so an empty input on an edit form keeps it. */
const isEditing = computed(() => Boolean(route.params.id));
</script>

<template>
    <AppPasswordInput
        v-if="mode === 'form'"
        :model-value="inputValue"
        :input-id="inputId"
        :described-by="describedBy"
        :invalid="invalid"
        :disabled="field.readonly"
        :placeholder="isEditing ? t('password_keep_current') : undefined"
        :generator-length="generatorLength"
        @update:model-value="emit('update:modelValue', $event || null)"
    />
    <span v-else class="text-muted">{{ t('password_hidden') }}</span>
</template>
