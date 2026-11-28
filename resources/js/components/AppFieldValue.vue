<script setup lang="ts">
import { computed } from 'vue';
import { resolveField } from '@/fields/registry';
import { displayedValue } from '@/lib/content';
import type { FieldDefinition } from '@/types';

/**
 * Shows one field's value the way the list page does, through the field's own component in index mode.
 *
 * Translatable values show the current content language, falling back to the main one. Public as
 * window.Admin.AppFieldValue, so widgets and published parts can show record values.
 */
const props = defineProps<{
    field: FieldDefinition;
    value: unknown;
    /** Text from the record's labels, such as a relationship's title. */
    displayValue?: string | Record<string, string>;
}>();

const component = computed(() => resolveField(props.field.component));
</script>

<template>
    <component :is="component" :field="field" mode="index" :model-value="displayedValue(field, value)" :display-value="displayValue" />
</template>
