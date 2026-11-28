<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldOption, FieldProps } from '@/types';

/**
 * A record of one of several resources. The value is `{ type, id }`, with the type resource's URI key.
 *
 * The form chooses the type first, then a record of that type, searched on the server.
 * Lists and the detail page show the type and the record's title.
 */
const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: { type: string; id: string | number } | null] }>();

interface MorphValue {
    type: string | null;
    id: string | number;
}

const route = useRoute();
const types = computed(() => (Array.isArray(props.field.meta.types) ? (props.field.meta.types as { key: string; label: string }[]) : []));
const typeOptions = computed(() => types.value.map((type) => ({ value: type.key, label: type.label })));

const value = computed<MorphValue | null>(() => {
    const raw = props.modelValue as Partial<MorphValue> | null | undefined;

    return raw && raw.id !== undefined && raw.id !== null ? { type: raw.type ?? null, id: raw.id } : null;
});
const typeLabel = computed(() => types.value.find((type) => type.key === value.value?.type)?.label ?? null);
const relatedTitle = computed(() => (typeof props.displayValue === 'string' ? props.displayValue : undefined));

/** The type chosen in the form: the value's, or the only one there is. */
const chosenType = ref<string | null>(null);
const options = ref<FieldOption[]>([]);
const isLoading = ref(false);
const hasMore = ref(false);
const loadError = ref<string | null>(null);
const selectedTitle = ref<string | undefined>(undefined);

let searchTimer: number | undefined;
let currentSearch = '';
let currentPage = 1;
let latestRequest = 0;

const recordValue = computed(() => (value.value && value.value.type === chosenType.value ? value.value.id : null));
const recordOptions = computed(() => options.value.map((option) => ({ value: option.id, label: option.title })));
const recordLabel = computed(() => selectedTitle.value ?? (value.value?.type === chosenType.value ? relatedTitle.value : undefined));

/**
 * Only the latest request applies, so a slow response cannot replace a newer search or another type's records.
 */
async function loadPage(searchTerm: string, page: number): Promise<void> {
    const type = chosenType.value;
    const requestNumber = ++latestRequest;

    if (type === null) {
        options.value = [];
        hasMore.value = false;

        return;
    }

    isLoading.value = true;

    try {
        const result = await api.fieldOptionPage(String(route.params.resource), props.field.attribute, searchTerm, page, { type });

        if (requestNumber !== latestRequest) {
            return;
        }

        const knownIds = new Set(page === 1 ? [] : options.value.map((option) => option.id));
        const newOptions = result.options.filter((option) => !knownIds.has(option.id));

        options.value = page === 1 ? newOptions : [...options.value, ...newOptions];
        hasMore.value = result.hasMore;
        currentSearch = searchTerm;
        currentPage = page;
        loadError.value = null;
    } catch (error) {
        if (requestNumber === latestRequest) {
            loadError.value = (error as ApiError).message;
            hasMore.value = false;
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

/**
 * Another type clears the chosen record, because its key belongs to the old type.
 */
function chooseType(type: string | number | null | (string | number)[]): void {
    if (Array.isArray(type)) {
        return;
    }

    chosenType.value = type === null ? null : String(type);
    selectedTitle.value = undefined;

    if (value.value !== null && value.value.type !== chosenType.value) {
        emit('update:modelValue', null);
    }

    loadPage('', 1);
}

function chooseRecord(id: string | number | null | (string | number)[]): void {
    if (Array.isArray(id)) {
        return;
    }

    if (id === null || chosenType.value === null) {
        selectedTitle.value = undefined;
        emit('update:modelValue', null);

        return;
    }

    selectedTitle.value = options.value.find((option) => option.id === id)?.title;
    emit('update:modelValue', { type: chosenType.value, id });
}

function onSearch(searchTerm: string): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => loadPage(searchTerm, 1), 300);
}

/** A value loaded from the server, such as on the edit form, sets the type. */
watch(
    () => value.value?.type,
    (type) => {
        const next = type ?? (types.value.length === 1 ? types.value[0].key : chosenType.value);

        if (next !== chosenType.value) {
            chosenType.value = next;

            if (props.mode === 'form' && !props.field.readonly) {
                loadPage('', 1);
            }
        }
    },
    { immediate: true },
);

watch(
    () => props.mode,
    (mode) => {
        if (mode === 'form' && !props.field.readonly && chosenType.value !== null && options.value.length === 0) {
            loadPage('', 1);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>

<template>
    <div v-if="mode === 'form'" class="flex flex-col gap-2">
        <div class="flex flex-col gap-2 sm:flex-row">
            <div class="sm:w-44 sm:flex-none">
                <AppSelect
                    :model-value="chosenType"
                    :options="typeOptions"
                    :placeholder="t('morph_type_placeholder')"
                    :input-id="inputId"
                    :described-by="describedBy"
                    :aria-label="t('morph_type', { field: field.label })"
                    :disabled="field.readonly"
                    :invalid="invalid"
                    @update:model-value="chooseType"
                />
            </div>
            <div class="min-w-0 flex-1">
                <AppSelect
                    :model-value="recordValue"
                    :options="recordOptions"
                    :selected-label="recordLabel"
                    :placeholder="chosenType === null ? t('morph_choose_type_first') : undefined"
                    :input-id="inputId ? `${inputId}-record` : undefined"
                    :described-by="describedBy"
                    :aria-label="t('morph_record', { field: field.label })"
                    :disabled="field.readonly || chosenType === null"
                    :invalid="invalid"
                    :loading="isLoading"
                    :has-more="hasMore"
                    remote
                    @update:model-value="chooseRecord"
                    @search="onSearch"
                    @load-more="loadPage(currentSearch, currentPage + 1)"
                />
            </div>
        </div>
        <p v-if="loadError" class="text-sm text-danger">{{ loadError }}</p>
    </div>
    <span v-else-if="value" class="inline-flex min-w-0 items-baseline gap-1.5">
        <span v-if="typeLabel" class="text-xs font-medium text-muted">{{ typeLabel }}</span>
        <span class="min-w-0 truncate">{{ relatedTitle ?? `#${value.id}` }}</span>
    </span>
    <span v-else class="text-muted">{{ t('empty') }}</span>
</template>
