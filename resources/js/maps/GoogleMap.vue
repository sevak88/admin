<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { MARKER_ZOOM, PIN_SVG, roundedPoint, samePoint } from '@/maps/points';
import type { MapPoint, MapProps } from '@/types';

/**
 * The `google` map driver. Google's script is added once, with the browser key from `options.key`, and never bundled.
 *
 * With `options.map_id` it draws an AdvancedMarkerElement, which Google requires a map ID for, and the classic Marker without one.
 * Only the few members used are typed here, so the package needs no @types/google.maps.
 */
interface LatLng {
    lat(): number;
    lng(): number;
}

interface GoogleListener {
    remove(): void;
}

interface GoogleMapInstance {
    setCenter(point: MapPoint): void;
    setZoom(zoom: number): void;
    getZoom(): number | undefined;
    addListener(event: string, handler: (event: { latLng: LatLng | null }) => void): GoogleListener;
}

interface GoogleMarker {
    map: GoogleMapInstance | null;
    position?: MapPoint | LatLng | null;
    gmpDraggable?: boolean;
    setMap?(map: GoogleMapInstance | null): void;
    setPosition?(point: MapPoint): void;
    setDraggable?(draggable: boolean): void;
    getPosition?(): LatLng | null;
    addListener(event: string, handler: () => void): GoogleListener;
}

interface GoogleMapsApi {
    importLibrary(name: 'maps'): Promise<{ Map: new (element: HTMLElement, options: Record<string, unknown>) => GoogleMapInstance }>;
    importLibrary(name: 'marker'): Promise<{
        AdvancedMarkerElement: new (options: Record<string, unknown>) => GoogleMarker;
        Marker: new (options: Record<string, unknown>) => GoogleMarker;
    }>;
}

declare global {
    interface Window {
        google?: { maps?: GoogleMapsApi };
        gm_authFailure?: () => void;
        __adminGoogleMapsReady?: () => void;
    }
}

const props = defineProps<MapProps>();
const emit = defineEmits<{ 'update:marker': [point: MapPoint] }>();

const element = ref<HTMLElement>();
const failed = ref(false);
let map: GoogleMapInstance | null = null;
let marker: GoogleMarker | null = null;
let markerLibrary: Awaited<ReturnType<GoogleMapsApi['importLibrary']>> | null = null;
let emitted: MapPoint | null = null;
const listeners: GoogleListener[] = [];
const isAdvanced = typeof props.options.map_id === 'string' && props.options.map_id !== '';
const t = (key: string) => window.Admin.t(key);

let pendingScript: Promise<GoogleMapsApi> | null = null;

function loadGoogle(key: string): Promise<GoogleMapsApi> {
    if (window.google?.maps?.importLibrary) {
        return Promise.resolve(window.google.maps);
    }

    pendingScript ??= new Promise<GoogleMapsApi>((resolve, reject) => {
        const script = document.createElement('script');
        const language = document.documentElement.lang || 'en';

        window.__adminGoogleMapsReady = () => (window.google?.maps ? resolve(window.google.maps) : reject(new Error('Google Maps did not load.')));
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&loading=async&v=weekly&language=${encodeURIComponent(language)}&callback=__adminGoogleMapsReady`;
        script.async = true;
        script.onerror = () => reject(new Error('Google Maps did not load.'));
        document.head.append(script);
    }).catch((error: unknown) => {
        pendingScript = null;

        throw error;
    });

    return pendingScript;
}

function choose(position: LatLng | MapPoint | null | undefined): void {
    if (!position) {
        return;
    }

    const lat = typeof position.lat === 'function' ? position.lat() : position.lat;
    const lng = typeof position.lng === 'function' ? position.lng() : position.lng;

    emitted = roundedPoint(lat, lng);
    emit('update:marker', emitted);
}

function pinElement(): HTMLElement {
    const pin = document.createElement('div');

    pin.innerHTML = PIN_SVG;
    pin.style.transform = 'translateY(4px)';

    return pin;
}

function showMarker(point: MapPoint | null): void {
    if (!map || !markerLibrary) {
        return;
    }

    if (point === null) {
        if (marker) {
            isAdvanced ? (marker.map = null) : marker.setMap?.(null);
        }

        marker = null;

        return;
    }

    if (marker) {
        isAdvanced ? (marker.position = point) : marker.setPosition?.(point);

        return;
    }

    marker = isAdvanced
        ? new markerLibrary.AdvancedMarkerElement({ map, position: point, gmpDraggable: props.editable, content: pinElement(), title: props.label })
        : new markerLibrary.Marker({ map, position: point, draggable: props.editable, title: props.label });

    listeners.push(marker.addListener('dragend', () => choose(isAdvanced ? marker?.position : marker?.getPosition?.())));
}

onMounted(async () => {
    const key = typeof props.options.key === 'string' ? props.options.key : '';

    if (key === '') {
        console.warn('[admin] The google map provider has no browser key. Set ADMIN_GOOGLE_MAPS_BROWSER_KEY or ADMIN_GOOGLE_MAPS_KEY.');
        failed.value = true;

        return;
    }

    // Google calls this when it refuses the key, after the map has already been drawn as a grey box.
    window.gm_authFailure = () => {
        failed.value = true;
    };

    try {
        const google = await loadGoogle(key);
        const { Map } = await google.importLibrary('maps');

        markerLibrary = await google.importLibrary('marker');

        if (!element.value) {
            return;
        }

        map = new Map(element.value, {
            center: props.marker ?? props.center,
            zoom: props.marker ? MARKER_ZOOM : props.zoom,
            mapId: isAdvanced ? props.options.map_id : undefined,
            streetViewControl: false,
            mapTypeControl: false,
            fullscreenControl: false,
            gestureHandling: 'cooperative',
            clickableIcons: false,
        });

        showMarker(props.marker);
        listeners.push(map.addListener('click', (event) => props.editable && choose(event.latLng)));
    } catch {
        failed.value = true;
    }
});

watch(
    () => props.marker,
    (point) => {
        showMarker(point);

        if (point && map && !samePoint(point, emitted)) {
            map.setCenter(point);
            map.setZoom(Math.max(map.getZoom() ?? 0, MARKER_ZOOM));
        }
    },
);

watch(
    () => props.editable,
    (editable) => (isAdvanced ? marker && (marker.gmpDraggable = editable) : marker?.setDraggable?.(editable)),
);

onBeforeUnmount(() => {
    listeners.forEach((listener) => listener.remove());

    if (marker) {
        isAdvanced ? (marker.map = null) : marker.setMap?.(null);
    }

    map = null;
    marker = null;
});
</script>

<template>
    <p v-if="failed" role="alert" class="rounded-md border border-danger bg-danger-soft px-3 py-2 text-sm text-danger">{{ t('map_unavailable') }}</p>
    <div v-else ref="element" role="region" :aria-label="label" class="admin-map h-72 w-full overflow-hidden rounded-md border border-line bg-raised" />
</template>
