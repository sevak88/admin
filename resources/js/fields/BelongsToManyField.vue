<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldOption, FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: (string | number)[]] }>();

/** Lists have no room for every related record, so they show this many and a count of the rest. */
const INDEX_LIMIT = 3;

const route = useRoute();
const options = ref<FieldOption[]>([]);
const isLoading = ref(false);
const hasMore = ref(false);
const loadError = ref<string | null>(null);

/** Titles of chosen records, from `labels` and from options picked since, so badges keep their text after a new search. */
const knownTitles = ref<Record<string, string>>(
    typeof props.displayValue === 'object' && props.displayValue !== null ? { ...props.displayValue } : {},
);

watch(
    () => props.displayValue,
    (titles) => {
        if (typeof titles === 'object' && titles !== null) {
            knownTitles.value = { ...knownTitles.value, ...titles };
        }
    },
);

let searchTimer: number | undefined;
let currentSearch = '';
let currentPage = 1;
let latestRequest = 0;

const chosenKeys = computed<(string | number)[]>(() => (Array.isArray(props.modelValue) ? (props.modelValue as (string | number)[]) : []));
const selectOptions = computed(() => options.value.map((option) => ({ value: option.id, label: option.title })));
const titleFor = (key: string | number): string => knownTitles.value[String(key)] ?? String(key);
const shownKeys = computed(() => (props.mode === 'index' ? chosenKeys.value.slice(0, INDEX_LIMIT) : chosenKeys.value));
const hiddenCount = computed(() => chosenKeys.value.length - shownKeys.value.length);

/**
 * The form's values of the fields this one depends on, sent so the server's dependsOn() callbacks can narrow the options.
 */
const dependsParams = computed((): Record<string, string> => {
    const attributes = props.field.depends_on ?? [];
    const params: Record<string, string> = {};

    if (attributes.length > 0) {
        params.depends = JSON.stringify(Object.fromEntries(attributes.map((attribute) => [attribute, props.formValues?.[attribute] ?? null])));
    }

    return params;
});

watch(dependsParams, (current, previous) => {
    if (props.mode === 'form' && !props.field.readonly && JSON.stringify(current) !== JSON.stringify(previous)) {
        void loadPage('', 1);
    }
});

/**
 * Only the latest request applies, so a slow response cannot replace a newer search.
 */
async function loadPage(searchTerm: string, page: number): Promise<void> {
    const requestNumber = ++latestRequest;

    isLoading.value = true;

    try {
        const result = await api.fieldOptionPage(String(route.params.resource), props.field.attribute, searchTerm, page, dependsParams.value);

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

function onLoadMore(): void {
    loadPage(currentSearch, currentPage + 1);
}

function onSearch(searchTerm: string): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => loadPage(searchTerm, 1), 300);
}

function onChange(value: string | number | null | (string | number)[]): void {
    const keys = Array.isArray(value) ? value : [];

    for (const option of options.value) {
        if (keys.some((key) => String(key) === String(option.id))) {
            knownTitles.value[String(option.id)] = option.title;
        }
    }

    emit('update:modelValue', keys);
}

onMounted(() => {
    if (props.mode === 'form' && !props.field.readonly) {
        loadPage('', 1);
    }
});

onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>

<template>
    <div v-if="mode === 'form'" class="flex flex-col gap-2">
        <AppSelect
            :model-value="chosenKeys"
            :options="selectOptions"
            :selected-labels="knownTitles"
            :input-id="inputId"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            :loading="isLoading"
            :has-more="hasMore"
            multiple
            remote
            @update:model-value="onChange"
            @search="onSearch"
            @load-more="onLoadMore"
        />
        <p v-if="loadError" class="text-sm text-danger">{{ loadError }}</p>
    </div>
    <span v-else-if="chosenKeys.length === 0" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="inline-flex flex-wrap items-center gap-1">
        <span v-for="key in shownKeys" :key="String(key)" class="inline-flex rounded bg-accent-soft px-2 py-0.5 text-xs font-medium text-accent">{{ titleFor(key) }}</span>
        <span v-if="hiddenCount > 0" class="text-xs text-muted">{{ t('and_more', { count: hiddenCount }) }}</span>
    </span>
</template>
