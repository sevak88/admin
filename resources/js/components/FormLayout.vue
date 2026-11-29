<script setup lang="ts">
import { CircleAlert, CircleCheck, Info, TriangleAlert } from 'lucide-vue-next';
import type { Component } from 'vue';
import FormSection from '@/components/FormSection.vue';
import { layoutFields, type LayoutNode } from '@/lib/layout';
import type { FieldDefinition } from '@/types';

/**
 * Draws the nodes of a form: sections, columns, headings and notes. The `field` slot draws each field, so the page keeps its state.
 */
withDefaults(
    defineProps<{
        nodes: LayoutNode[];
        /** The form's errors by key. */
        errors: Readonly<Record<string, string[]>>;
        /** The level of headings here, one below the page's or the tab's. */
        headingLevel?: number;
    }>(),
    { headingLevel: 2 },
);

defineSlots<{ field(props: { field: FieldDefinition }): unknown }>();

const columnClasses: Record<number, string> = {
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-2 lg:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
};

const tones: Record<string, { classes: string; icon: Component; iconClasses: string }> = {
    info: { classes: 'border-accent/30 bg-accent-soft', icon: Info, iconClasses: 'text-accent' },
    success: { classes: 'border-success/30 bg-success-soft', icon: CircleCheck, iconClasses: 'text-success' },
    warning: { classes: 'border-warning/30 bg-warning-soft', icon: TriangleAlert, iconClasses: 'text-warning' },
    danger: { classes: 'border-danger/30 bg-danger-soft', icon: CircleAlert, iconClasses: 'text-danger' },
};

const toneOf = (tone: string) => tones[tone] ?? tones.info;
</script>

<template>
    <template v-for="node in nodes" :key="node.type === 'field' ? node.field.attribute : node.id">
        <slot v-if="node.type === 'field'" name="field" :field="node.field" />

        <FormSection
            v-else-if="node.type === 'section'"
            :id="`form-section-${node.key}`"
            :label="node.label"
            :description="node.description"
            :collapsible="node.collapsible"
            :collapsed="node.collapsed"
            :heading-level="headingLevel"
            :attributes="layoutFields(node.items).map((field) => field.attribute)"
            :errors="errors"
        >
            <FormLayout :nodes="node.items" :errors="errors" :heading-level="headingLevel + 1">
                <template #field="{ field }"><slot name="field" :field="field" /></template>
            </FormLayout>
        </FormSection>

        <div v-else-if="node.type === 'columns'" class="grid items-start gap-x-4 gap-y-6" :class="columnClasses[node.columns]" data-form-columns>
            <FormLayout :nodes="node.items" :errors="errors" :heading-level="headingLevel">
                <template #field="{ field }"><slot name="field" :field="field" /></template>
            </FormLayout>
        </div>

        <div v-else-if="node.type === 'heading'" data-form-heading>
            <component :is="`h${headingLevel}`" class="text-base font-semibold">{{ node.label }}</component>
            <p v-if="node.description" class="mt-0.5 text-sm text-muted">{{ node.description }}</p>
        </div>

        <div v-else role="note" class="flex gap-3 rounded-lg border p-3 text-sm text-ink" :class="toneOf(node.tone).classes" :data-form-note="node.tone">
            <component :is="toneOf(node.tone).icon" class="mt-0.5 size-4 flex-none" :class="toneOf(node.tone).iconClasses" aria-hidden="true" />
            <p class="min-w-0 break-words whitespace-pre-line">{{ node.text }}</p>
        </div>
    </template>
</template>
