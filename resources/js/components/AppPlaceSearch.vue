<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { inputClasses } from '@/fields/styles';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { Place } from '@/types';

/**
 * The place search of Address and Location fields: a combobox whose suggestions come from the field's places route.
 *
 * With `asYouType` it asks 300 ms after the last key from 3 characters, otherwise only on Enter or the Search button,
 * as Nominatim's usage policy asks. A suggestion without a point is completed through `places/find` when chosen.
 */
const props = withDefaults(
    defineProps<{
        uriKey: string;
        attribute: string;
        recordId: string | null;
        /** The input's text. An Address stores it, a Location's search keeps it only while searching. */
        modelValue: string;
        asYouType: boolean;
        placeholder: string;
        inputId?: string;
        describedBy?: string;
        label?: string;
        invalid?: boolean;
        disabled?: boolean;
    }>(),
    { inputId: undefined, describedBy: undefined, label: undefined, invalid: false, disabled: false },
);

const emit = defineEmits<{ 'update:modelValue': [text: string]; choose: [place: Place] }>();

const MIN_LENGTH = 3;
const listId = useId();
const places = ref<Place[]>([]);
const isOpen = ref(false);
const activeIndex = ref(-1);
const status = ref<'idle' | 'searching' | 'done' | 'failed'>('idle');
let searchTimer: number | undefined;
let latestRequest = 0;
let session = newSession();

const activeId = computed(() => (isOpen.value && activeIndex.value >= 0 ? `${listId}-${activeIndex.value}` : undefined));
const statusText = computed(() => {
    switch (status.value) {
        case 'searching':
            return t('place_searching');
        case 'failed':
            return t('place_search_failed');
        case 'done':
            return places.value.length === 0 ? t('place_no_results') : t('place_results', { count: places.value.length });
        default:
            return '';
    }
});

/** One token per search and the choice it ends with, which Google bills as one session. randomUUID needs a secure page. */
function newSession(): string {
    return typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

/** Only the latest request applies, so a slow answer for older text cannot replace a newer one. */
async function search(text: string): Promise<void> {
    const requestNumber = ++latestRequest;

    status.value = 'searching';
    isOpen.value = true;

    try {
        const found = await api.searchPlaces(props.uriKey, props.attribute, text, session, props.recordId);

        if (requestNumber === latestRequest) {
            places.value = found;
            activeIndex.value = found.length > 0 ? 0 : -1;
            status.value = 'done';
        }
    } catch {
        if (requestNumber === latestRequest) {
            places.value = [];
            status.value = 'failed';
        }
    }
}

function onInput(event: Event): void {
    const text = (event.target as HTMLInputElement).value;

    emit('update:modelValue', text);
    window.clearTimeout(searchTimer);
    latestRequest++;

    if (!props.asYouType || text.trim().length < MIN_LENGTH) {
        close();

        return;
    }

    searchTimer = window.setTimeout(() => search(text.trim()), 300);
}

function searchNow(): void {
    const text = props.modelValue.trim();

    window.clearTimeout(searchTimer);

    if (text.length >= 2) {
        search(text);
    }
}

async function choose(place: Place): Promise<void> {
    const requestNumber = ++latestRequest;

    close();

    if (place.lat === null || place.lng === null) {
        status.value = 'searching';

        try {
            place = await api.findPlace(props.uriKey, props.attribute, place.id, session, props.recordId);
        } catch {
            status.value = requestNumber === latestRequest ? 'failed' : status.value;

            return;
        }

        if (requestNumber !== latestRequest) {
            return;
        }

        status.value = 'idle';
    }

    session = newSession();
    emit('choose', place);
}

function close(): void {
    isOpen.value = false;
    activeIndex.value = -1;

    if (status.value !== 'failed') {
        status.value = 'idle';
    }
}

/** Enter chooses the highlighted place, or searches without autocomplete. Either way it never submits the form. */
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        if (!isOpen.value || places.value.length === 0) {
            return;
        }

        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;

        activeIndex.value = (activeIndex.value + step + places.value.length) % places.value.length;
    } else if (event.key === 'Enter') {
        if (isOpen.value && activeIndex.value >= 0) {
            event.preventDefault();
            choose(places.value[activeIndex.value]);
        } else if (!props.asYouType) {
            event.preventDefault();
            searchNow();
        }
    } else if (event.key === 'Escape' && isOpen.value) {
        event.preventDefault();
        event.stopPropagation();
        latestRequest++;
        close();
    }
}

onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>

<template>
    <div class="relative">
        <div class="flex items-center gap-2">
            <input
                :id="inputId"
                type="text"
                role="combobox"
                :value="modelValue"
                :placeholder="placeholder"
                :disabled="disabled"
                autocomplete="off"
                :aria-label="label"
                :aria-expanded="isOpen"
                :aria-controls="listId"
                aria-autocomplete="list"
                :aria-activedescendant="activeId"
                :aria-invalid="invalid || undefined"
                :aria-describedby="describedBy"
                :aria-busy="status === 'searching' || undefined"
                :class="inputClasses"
                data-place-search
                @input="onInput"
                @keydown="onKeydown"
                @blur="close"
            />
            <button
                v-if="!asYouType"
                type="button"
                class="flex-none rounded-md border border-line bg-surface px-3 py-2 text-sm font-medium text-ink hover:bg-raised disabled:opacity-50"
                :disabled="disabled || modelValue.trim().length < 2 || status === 'searching'"
                data-place-search-button
                @click="searchNow"
            >
                {{ t('place_search') }}
            </button>
        </div>

        <ul
            v-show="isOpen && places.length > 0"
            :id="listId"
            role="listbox"
            :aria-label="label ?? placeholder"
            class="absolute top-full left-0 z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-md bg-overlay p-1 shadow-overlay"
        >
            <li
                v-for="(place, index) in places"
                :id="`${listId}-${index}`"
                :key="place.id"
                role="option"
                :aria-selected="index === activeIndex"
                class="cursor-pointer rounded px-2 py-1.5 text-sm text-ink"
                :class="{ 'bg-accent-soft': index === activeIndex }"
                @pointerenter="activeIndex = index"
                @mousedown.prevent
                @click="choose(place)"
            >
                {{ place.label }}
            </li>
        </ul>

        <p class="sr-only" role="status" aria-live="polite">{{ statusText }}</p>
        <p v-if="status === 'failed' || (status === 'done' && places.length === 0)" class="mt-1 text-sm" :class="status === 'failed' ? 'text-danger' : 'text-muted'" aria-hidden="true">
            {{ statusText }}
        </p>
    </div>
</template>
