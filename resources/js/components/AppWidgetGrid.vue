<script setup lang="ts">
import AppWidget from '@/components/AppWidget.vue';
import type { WidgetDefinition } from '@/types';

/**
 * Lays widgets out on a twelve-column grid by their width. Below sm every widget takes a row,
 * and from sm to lg quarter and third widths take half a row so numbers stay readable.
 */
defineProps<{ widgets: WidgetDefinition[] }>();

const widthClasses: Record<string, string> = {
    '1/4': 'sm:col-span-6 lg:col-span-3',
    '1/3': 'sm:col-span-6 lg:col-span-4',
    '1/2': 'sm:col-span-6',
    '2/3': 'sm:col-span-12 lg:col-span-8',
    '3/4': 'sm:col-span-12 lg:col-span-9',
    full: 'sm:col-span-12',
};
</script>

<template>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-12">
        <div v-for="widget in widgets" :key="widget.key" class="min-w-0" :class="widthClasses[widget.width] ?? widthClasses.full" :data-widget="widget.key">
            <AppWidget :widget="widget" />
        </div>
    </div>
</template>
