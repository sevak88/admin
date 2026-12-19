<script setup lang="ts">
import * as L from 'leaflet';
import leafletStyles from 'leaflet/dist/leaflet.css?inline';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { MARKER_ZOOM, PIN_SVG, roundedPoint, samePoint } from '@/maps/points';
import type { MapPoint, MapProps } from '@/types';

/**
 * The `leaflet` map driver: tiles from `options.tiles`, such as OpenStreetMap's, and one marker.
 *
 * Map objects are kept out of Vue's reactivity, because Leaflet changes them itself.
 */
const props = defineProps<MapProps>();
const emit = defineEmits<{ 'update:marker': [point: MapPoint] }>();

const element = ref<HTMLElement>();
let map: L.Map | null = null;
let marker: L.Marker | null = null;
let resizeObserver: ResizeObserver | null = null;
/** The last point this map emitted, so the view only moves for points from outside, such as a chosen place. */
let emitted: MapPoint | null = null;

const pin = L.divIcon({ html: PIN_SVG, className: 'admin-map-pin', iconSize: [32, 40], iconAnchor: [16, 39] });

function addStyles(): void {
    if (document.querySelector('style[data-admin-map-styles="leaflet"]')) {
        return;
    }

    const style = document.createElement('style');

    style.dataset.adminMapStyles = 'leaflet';
    // The transparent outline closes the hairline gaps between tiles that show when the map sits on a fractional pixel.
    style.textContent = `${leafletStyles}\n.admin-map-pin { background: none; border: 0; }\n.admin-map .leaflet-tile { outline: 1px solid transparent; }`;
    document.head.append(style);
}

function choose(lat: number, lng: number): void {
    emitted = roundedPoint(lat, lng);
    emit('update:marker', emitted);
}

function showMarker(point: MapPoint | null): void {
    if (!map) {
        return;
    }

    if (point === null) {
        marker?.remove();
        marker = null;

        return;
    }

    if (marker) {
        marker.setLatLng([point.lat, point.lng]);
    } else {
        marker = L.marker([point.lat, point.lng], { icon: pin, draggable: props.editable, keyboard: false, title: props.label }).addTo(map);
        marker.on('dragend', () => {
            const position = marker!.getLatLng();

            choose(position.lat, position.lng);
        });
    }
}

onMounted(() => {
    addStyles();

    const tiles = typeof props.options.tiles === 'string' ? props.options.tiles : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    const maxZoom = typeof props.options.max_zoom === 'number' ? props.options.max_zoom : 19;

    map = L.map(element.value!, { scrollWheelZoom: false, maxZoom });
    L.tileLayer(tiles, { attribution: typeof props.options.attribution === 'string' ? props.options.attribution : '', maxZoom }).addTo(map);

    if (props.marker) {
        map.setView([props.marker.lat, props.marker.lng], Math.min(MARKER_ZOOM, maxZoom));
    } else {
        map.setView([props.center.lat, props.center.lng], props.zoom);
    }

    showMarker(props.marker);

    map.on('click', (event: L.LeafletMouseEvent) => {
        if (props.editable) {
            choose(event.latlng.lat, event.latlng.lng);
        }
    });

    // Maps inside closed tabs or sections start with no size, so redraw when they appear.
    resizeObserver = new ResizeObserver(() => map?.invalidateSize());
    resizeObserver.observe(element.value!);
});

watch(
    () => props.marker,
    (point) => {
        showMarker(point);

        if (point && map && !samePoint(point, emitted)) {
            map.setView([point.lat, point.lng], Math.max(map.getZoom(), MARKER_ZOOM));
        }
    },
);

watch(
    () => props.editable,
    (editable) => (editable ? marker?.dragging?.enable() : marker?.dragging?.disable()),
);

onBeforeUnmount(() => {
    resizeObserver?.disconnect();
    map?.remove();
    map = null;
    marker = null;
});
</script>

<template>
    <div ref="element" role="region" :aria-label="label" class="admin-map isolate h-72 w-full overflow-hidden rounded-md border border-line bg-raised" :class="{ 'cursor-crosshair': editable }" />
</template>
