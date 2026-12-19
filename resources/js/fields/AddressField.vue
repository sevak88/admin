<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppMap from '@/components/AppMap.vue';
import AppPlaceSearch from '@/components/AppPlaceSearch.vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps, MapPoint, Place } from '@/types';

/**
 * An address as {address, lat, lng, parts}, with lat and lng only with coordinates() and parts only with parts(), or null.
 *
 * Choosing a suggestion sets the text, the point and every part. Typing changes only the text, and moving the marker
 * only the point, so a corrected typo keeps the parts. Clearing the text clears everything.
 * It cannot be published with admin:publish, because it uses AppMap and AppPlaceSearch.
 */
interface AddressValue {
    address: string;
    lat: number | null;
    lng: number | null;
    parts: Record<string, string | null>;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, unknown> | null] }>();

const route = useRoute();
const recordId = computed(() => (props.recordId !== undefined ? props.recordId : route.params.id ? String(route.params.id) : null));
const meta = computed(() => props.field.meta);
const hasCoordinates = computed(() => meta.value.coordinates === true);
const partNames = computed(() => (Array.isArray(meta.value.parts) ? (meta.value.parts as string[]) : []));
const center = computed<MapPoint>(() => {
    const [lat, lng] = Array.isArray(meta.value.center) ? (meta.value.center as number[]) : [20, 0];

    return { lat, lng };
});

/** A working copy, because props only change when the form re-renders, so two changes in one tick would lose the first. */
const value = ref<AddressValue>({ address: '', lat: null, lng: null, parts: {} });

watch(
    () => props.modelValue,
    (given) => {
        const stored = given !== null && typeof given === 'object' ? (given as Partial<AddressValue>) : {};

        value.value = {
            address: typeof stored.address === 'string' ? stored.address : '',
            lat: typeof stored.lat === 'number' ? stored.lat : null,
            lng: typeof stored.lng === 'number' ? stored.lng : null,
            parts: Object.fromEntries(partNames.value.map((part) => [part, stored.parts?.[part] ?? null])),
        };
    },
    { immediate: true },
);

const point = computed<MapPoint | null>(() => (value.value.lat !== null && value.value.lng !== null ? { lat: value.value.lat, lng: value.value.lng } : null));

function update(changes: Partial<AddressValue>): void {
    value.value = { ...value.value, ...changes };

    const { address, lat, lng, parts } = value.value;
    const isEmpty = address.trim() === '' && lat === null && Object.values(parts).every((part) => part === null);

    emit(
        'update:modelValue',
        isEmpty
            ? null
            : {
                  address: address === '' ? null : address,
                  ...(hasCoordinates.value ? { lat, lng } : {}),
                  ...(partNames.value.length > 0 ? { parts } : {}),
              },
    );
}

function onText(text: string): void {
    if (text.trim() === '') {
        update({ address: text, lat: null, lng: null, parts: Object.fromEntries(partNames.value.map((part) => [part, null])) });

        return;
    }

    update({ address: text });
}

function onChoose(place: Place): void {
    update({
        address: place.label,
        lat: place.lat,
        lng: place.lng,
        parts: Object.fromEntries(partNames.value.map((part) => [part, place.parts[part] ?? null])),
    });
}
</script>

<template>
    <div v-if="mode === 'form'" class="grid gap-2">
        <AppPlaceSearch
            v-if="meta.autocomplete === true"
            :uri-key="String(route.params.resource)"
            :attribute="field.attribute"
            :record-id="recordId"
            :model-value="value.address"
            :as-you-type="meta.as_you_type === true"
            :placeholder="t('address_placeholder')"
            :input-id="inputId"
            :described-by="describedBy"
            :invalid="invalid || Boolean(errors?.address)"
            :disabled="field.readonly"
            @update:model-value="onText"
            @choose="onChoose"
        />
        <input
            v-else
            :id="inputId"
            type="text"
            :value="value.address"
            :disabled="field.readonly"
            autocomplete="street-address"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :class="inputClasses"
            @input="onText(($event.target as HTMLInputElement).value)"
        />
        <template v-if="hasCoordinates">
            <AppMap
                :options="(meta.map as Record<string, unknown>) ?? {}"
                :marker="point"
                :center="center"
                :zoom="Number(meta.zoom ?? 2)"
                :label="t('map_label', { field: field.label })"
                :editable="!field.readonly"
                @update:marker="update({ lat: $event.lat, lng: $event.lng })"
            />
            <p v-if="!field.readonly" class="text-xs text-muted">{{ t('map_hint') }}</p>
        </template>
    </div>
    <span v-else-if="mode === 'index'" :class="{ 'text-muted': !value.address }">{{ value.address || t('empty') }}</span>
    <div v-else class="grid gap-2">
        <span :class="{ 'text-muted': !value.address }">{{ value.address || t('empty') }}</span>
        <AppMap
            v-if="point"
            :options="(meta.map as Record<string, unknown>) ?? {}"
            :marker="point"
            :center="center"
            :zoom="Number(meta.zoom ?? 2)"
            :label="t('map_label', { field: field.label })"
        />
    </div>
</template>
