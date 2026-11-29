<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Forms leave out fields with `meta.hidden_input` and send their value anyway, so this only draws a list column.
 */
const props = defineProps<FieldProps>();

const isEmpty = computed(() => props.modelValue === null || props.modelValue === undefined || props.modelValue === '');
</script>

<template>
    <span v-if="mode !== 'form'" :class="{ 'text-muted': isEmpty }">{{ isEmpty ? t('empty') : modelValue }}</span>
</template>
