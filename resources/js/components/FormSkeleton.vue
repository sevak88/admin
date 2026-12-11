<!-- The form's shape while its record loads: the card, the tab list, a label and an input per field of the first tab, and the footer. -->
<script setup lang="ts">
import { computed } from 'vue';
import type { FieldDefinition } from '@/types';

const props = defineProps<{
    /** The fields of the panel that opens first. */
    fields: FieldDefinition[];
    /** How many tabs the form has, or 0 without tabs. */
    tabCount: number;
}>();

/** Components drawn as tall boxes, as their inputs are. */
const tallComponents = new Set(['textarea', 'rich-text', 'markdown', 'code', 'key-value', 'repeater', 'gallery', 'file-manager', 'media', 'file', 'permissions']);
const labelWidths = ['w-24', 'w-32', 'w-20', 'w-28', 'w-36'];

/** One row per field, at least three so an empty panel still reads as a form, and at most eight. */
const rows = computed(() => {
    const fields = props.fields.slice(0, 8);

    return (fields.length > 0 ? fields.map((field) => tallComponents.has(field.component)) : [false, false, false]).map((isTall, index) => ({
        isTall,
        labelWidth: labelWidths[index % labelWidths.length],
    }));
});
</script>

<template>
    <div class="mt-5 rounded-lg bg-surface shadow-card" aria-hidden="true" data-form-skeleton>
        <div :class="tabCount > 0 ? 'md:grid md:grid-cols-[13rem_minmax(0,1fr)]' : ''">
            <div v-if="tabCount > 0" class="rounded-t-lg bg-raised p-3 md:rounded-tr-none md:py-4">
                <div class="h-9 animate-pulse rounded-md bg-line motion-reduce:animate-none md:hidden" />
                <div class="hidden flex-col gap-2 px-3 py-1 md:flex">
                    <div class="mb-2 h-2.5 w-20 animate-pulse rounded bg-line motion-reduce:animate-none" />
                    <div v-for="tab in tabCount" :key="tab" class="h-4 animate-pulse rounded bg-line motion-reduce:animate-none" :class="tab === 1 ? 'w-3/4' : 'w-1/2'" />
                </div>
            </div>
            <div class="min-w-0">
                <div v-if="tabCount > 0" class="flex min-h-16 flex-col justify-center gap-2 border-b border-line-soft px-6 py-3">
                    <div class="h-4 w-32 animate-pulse rounded bg-line motion-reduce:animate-none" />
                    <div class="h-2.5 w-16 animate-pulse rounded bg-line motion-reduce:animate-none" />
                </div>
                <div class="flex flex-col gap-6 p-6">
                    <div v-for="(row, index) in rows" :key="index" class="flex flex-col gap-2">
                        <div class="h-3.5 animate-pulse rounded bg-line motion-reduce:animate-none" :class="row.labelWidth" />
                        <div class="animate-pulse rounded-md bg-raised motion-reduce:animate-none" :class="row.isTall ? 'h-28' : 'h-10'" />
                    </div>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2 rounded-b-lg border-t border-line bg-raised px-4 py-3 sm:px-6">
            <div class="h-9 w-28 animate-pulse rounded-md bg-line motion-reduce:animate-none" />
            <div class="h-9 w-20 animate-pulse rounded-md bg-line motion-reduce:animate-none" />
        </div>
    </div>
</template>
