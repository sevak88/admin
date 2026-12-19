<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppMap from '@/components/AppMap.vue';
import AppPlaceSearch from '@/components/AppPlaceSearch.vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps, MapPoint, Place } from '@/types';

/**
 * A point as {lat, lng}, or null. A click or a drag on the map places it, and two inputs let it be typed,
 * which keyboard users need. search() adds a place search that only moves the marker.
 * It cannot be published with admin:publish, because it uses AppMap and AppPlaceSearch.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: { lat: number | null; lng: number | null } | null] }>();

const route = useRoute();
const recordId = computed(() => (props.recordId !== undefined ? props.recordId : route.params.id ? String(route.params.id) : null));
const meta = computed(() => props.field.meta);
const center = computed<MapPoint>(() => {
    const [lat, lng] = Array.isArray(meta.value.center) ? (meta.value.center as number[]) : [20, 0];

    return { lat, lng };
});
const searchText = ref('');

/** The inputs' text, kept apart from the value so a half-typed number such as "40." stays as typed. */
const latText = ref('');
const lngText = ref('');

const point = computed<MapPoint | null>(() => {
    const value = props.modelValue as Partial<MapPoint> | null;

    return value !== null && typeof value === 'object' && typeof value.lat === 'number' && typeof value.lng === 'number' ? { lat: value.lat, lng: value.lng } : null;
});

function parsed(text: string): number | null {
    return text.trim() === '' || Number.isNaN(Number(text)) ? null : Number(text);
}

/** The inputs are only rewritten when their text no longer means the value, such as after a click on the map. */
watch(
    () => props.modelValue,
    (value) => {
        const given = value !== null && typeof value === 'object' ? (value as Partial<Record<'lat' | 'lng', unknown>>) : {};
        const lat = typeof given.lat === 'number' ? given.lat : null;
        const lng = typeof given.lng === 'number' ? given.lng : null;

        if (parsed(latText.value) !== lat) {
            latText.value = lat === null ? '' : String(lat);
        }

        if (parsed(lngText.value) !== lng) {
            lngText.value = lng === null ? '' : String(lng);
        }
    },
    { immediate: true },
);

function onTyped(): void {
    const lat = parsed(latText.value);
    const lng = parsed(lngText.value);

    emit('update:modelValue', lat === null && lng === null ? null : { lat, lng });
}

function place(newPoint: MapPoint | null): void {
    latText.value = newPoint === null ? '' : String(newPoint.lat);
    lngText.value = newPoint === null ? '' : String(newPoint.lng);
    emit('update:modelValue', newPoint);
}

function onChoose(found: Place): void {
    searchText.value = found.label;

    if (found.lat !== null && found.lng !== null) {
        place({ lat: found.lat, lng: found.lng });
    }
}

/** Mark the coordinate that has an error, or both when the error is about the whole point. */
function coordinateInvalid(coordinate: 'lat' | 'lng'): boolean {
    return Boolean(props.errors?.[coordinate]) || (Boolean(props.invalid) && !props.errors?.lat && !props.errors?.lng);
}

const shortPoint = computed(() => (point.value ? `${point.value.lat.toFixed(5)}, ${point.value.lng.toFixed(5)}` : null));
</script>

<template>
    <div v-if="mode === 'form'" class="grid gap-2">
        <AppPlaceSearch
            v-if="meta.search === true && !field.readonly"
            v-model="searchText"
            :uri-key="String(route.params.resource)"
            :attribute="field.attribute"
            :record-id="recordId"
            :as-you-type="meta.as_you_type === true"
            :placeholder="t('place_search_placeholder')"
            :label="t('place_search_placeholder')"
            @choose="onChoose"
        />
        <AppMap
            :options="(meta.map as Record<string, unknown>) ?? {}"
            :marker="point"
            :center="center"
            :zoom="Number(meta.zoom ?? 2)"
            :label="t('map_label', { field: field.label })"
            :editable="!field.readonly"
            @update:marker="place"
        />
        <div class="flex flex-wrap items-end gap-3">
            <label class="grid gap-1 text-xs text-muted">
                {{ t('location_latitude') }}
                <input
                    :id="inputId"
                    v-model="latText"
                    type="text"
                    inputmode="decimal"
                    autocomplete="off"
                    :disabled="field.readonly"
                    :aria-describedby="describedBy"
                    :aria-invalid="coordinateInvalid('lat') || undefined"
                    :class="[inputClasses, 'w-40 font-mono']"
                    @input="onTyped"
                />
            </label>
            <label class="grid gap-1 text-xs text-muted">
                {{ t('location_longitude') }}
                <input
                    v-model="lngText"
                    type="text"
                    inputmode="decimal"
                    autocomplete="off"
                    :disabled="field.readonly"
                    :aria-describedby="describedBy"
                    :aria-invalid="coordinateInvalid('lng') || undefined"
                    :class="[inputClasses, 'w-40 font-mono']"
                    @input="onTyped"
                />
            </label>
            <button
                v-if="!field.readonly && (point !== null || latText !== '' || lngText !== '')"
                type="button"
                class="rounded-md border border-line bg-surface px-3 py-2 text-sm font-medium text-ink hover:bg-raised"
                data-location-clear
                @click="place(null)"
            >
                {{ t('location_clear') }}
            </button>
        </div>
        <p v-if="!field.readonly" class="text-xs text-muted">{{ t('map_hint') }}</p>
    </div>
    <span v-else-if="mode === 'index'" class="font-mono text-sm" :class="{ 'text-muted': !shortPoint }">{{ shortPoint ?? t('empty') }}</span>
    <div v-else class="grid gap-2">
        <AppMap v-if="point" :options="(meta.map as Record<string, unknown>) ?? {}" :marker="point" :center="center" :zoom="Number(meta.zoom ?? 2)" :label="t('map_label', { field: field.label })" />
        <span class="font-mono text-sm" :class="{ 'text-muted': !point }">{{ point ? `${point.lat}, ${point.lng}` : t('empty') }}</span>
    </div>
</template>
