<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldOption, FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | number | null] }>();

const route = useRoute();
const options = ref<FieldOption[]>([]);
const isLoading = ref(false);
const hasMore = ref(false);
const loadError = ref<string | null>(null);
const selectedTitle = ref<string | undefined>(undefined);

let searchTimer: number | undefined;
let currentSearch = '';
let currentPage = 1;
let latestRequest = 0;

/** The related title from `labels`, which is always text for a single relationship. */
const relatedTitle = computed(() => (typeof props.displayValue === 'string' ? props.displayValue : undefined));

const selectOptions = computed(() => options.value.map((option) => ({ value: option.id, label: option.title })));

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

/**
 * AppSelect's event also covers multiple mode, which this single relationship never uses.
 */
function onChange(value: string | number | null | (string | number)[]): void {
    if (Array.isArray(value)) {
        return;
    }

    selectedTitle.value = options.value.find((option) => option.id === value)?.title;
    emit('update:modelValue', value);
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
            :model-value="modelValue"
            :options="selectOptions"
            :selected-label="selectedTitle ?? relatedTitle"
            :input-id="inputId"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            :loading="isLoading"
            :has-more="hasMore"
            remote
            @update:model-value="onChange"
            @search="onSearch"
            @load-more="onLoadMore"
        />
        <p v-if="loadError" class="text-sm text-danger">{{ loadError }}</p>
    </div>
    <span v-else :class="{ 'text-muted': !relatedTitle }">{{ relatedTitle ?? t('empty') }}</span>
</template>
