<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldOption, FilterProps, FilterValue } from '@/types';

const props = defineProps<FilterProps>();
const emit = defineEmits<{ 'update:modelValue': [value: FilterValue] }>();

const options = ref<FieldOption[]>([]);
const isLoading = ref(false);
const hasMore = ref(false);
const loadError = ref<string | null>(null);
const selectedTitle = ref<string | undefined>(undefined);

let searchTimer: number | undefined;
let currentSearch = '';
let currentPage = 1;
let latestRequest = 0;

const selectOptions = computed(() => options.value.map((option) => ({ value: String(option.id), label: option.title })));
const selected = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : null));

/**
 * Only the latest request applies, so a slow response cannot replace a newer search.
 */
async function loadPage(searchTerm: string, page: number): Promise<void> {
    const requestNumber = ++latestRequest;

    isLoading.value = true;

    try {
        const result = await api.filterOptionPage(props.uriKey, props.filter.key, searchTerm, page);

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

function onSearch(searchTerm: string): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => loadPage(searchTerm, 1), 300);
}

function onChange(value: string | number | null | (string | number)[]): void {
    if (Array.isArray(value)) {
        return;
    }

    selectedTitle.value = options.value.find((option) => String(option.id) === String(value))?.title;
    emit('update:modelValue', value === null ? null : String(value));
}

onMounted(() => loadPage('', 1));
onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>

<template>
    <div class="flex flex-col gap-1">
        <AppSelect
            :model-value="selected"
            :options="selectOptions"
            :selected-label="selectedTitle ?? valueLabel ?? undefined"
            :input-id="inputId"
            :aria-label="filter.label"
            :placeholder="t('filter_any')"
            :loading="isLoading"
            :has-more="hasMore"
            remote
            @update:model-value="onChange"
            @search="onSearch"
            @load-more="loadPage(currentSearch, currentPage + 1)"
        />
        <p v-if="loadError" class="text-sm text-danger">{{ loadError }}</p>
    </div>
</template>
