<script setup lang="ts">
import { defineAsyncComponent, h } from 'vue';
import { t } from '@/lib/i18n';
import { loadMapDriver } from '@/lib/maps';
import type { MapPoint } from '@/types';

/**
 * A field's map, drawn by the driver its provider names. The drivers live in dist/admin-maps.js,
 * so screens without a map never download Leaflet.
 */
const props = withDefaults(
    defineProps<{
        options: Record<string, unknown>;
        marker: MapPoint | null;
        center: MapPoint;
        zoom: number;
        label: string;
        editable?: boolean;
    }>(),
    { editable: false },
);

const emit = defineEmits<{ 'update:marker': [point: MapPoint] }>();

const Driver = defineAsyncComponent({
    loader: () => loadMapDriver(typeof props.options.driver === 'string' ? props.options.driver : 'leaflet'),
    loadingComponent: {
        render: () => h('div', { class: 'h-72 animate-pulse rounded-md border border-line bg-raised motion-reduce:animate-none', 'aria-busy': 'true' }),
    },
    errorComponent: {
        render: () => h('p', { role: 'alert', class: 'rounded-md border border-danger bg-danger-soft px-3 py-2 text-sm text-danger' }, t('map_unavailable')),
    },
    delay: 0,
});
</script>

<template>
    <Driver :marker="marker" :center="center" :zoom="zoom" :editable="editable" :options="options" :label="label" @update:marker="emit('update:marker', $event)" />
</template>
