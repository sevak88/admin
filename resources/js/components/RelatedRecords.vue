<script setup lang="ts">
import { ChevronLeft, ChevronRight, Eye, Pencil, Plus, Search, Unlink } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { displayedValue } from '@/lib/content';
import { t } from '@/lib/i18n';
import { showNotice, useResource } from '@/lib/state';
import type { AdminRecord, FieldOption, FieldDefinition, PaginatedRecords } from '@/types';

/**
 * The related records of one parent, for a HasMany field on the detail page.
 *
 * Search and paging stay in this component rather than the URL, because a detail page can show several lists.
 */
const props = defineProps<{
    field: FieldDefinition;
    parentUriKey: string;
    parentId: string;
    /** The parent's primary key, which a new related record's BelongsTo field starts with. */
    parentKey: unknown;
    parentTitle: string;
}>();

const relatedUriKey = computed(() => String(props.field.meta.resource ?? ''));
const related = useResource(() => relatedUriKey.value);
const inverseAttribute = computed(() => (typeof props.field.meta.inverse === 'string' ? props.field.meta.inverse : null));
/** Every row has the same parent, so the column of the inverse BelongsTo field is left out. */
const columns = computed(() => (related.value?.columns ?? []).filter((column) => column.attribute !== inverseAttribute.value));

const records = ref<PaginatedRecords | null>(null);
const loadError = ref<string | null>(null);
const isLoading = ref(false);
const searchTerm = ref('');
const page = ref(1);
const headingId = computed(() => `related-${props.field.attribute}`);

let searchTimer: number | undefined;
let latestRequest = 0;

/** The actions column stays pinned right, as on the list page, with a shadow while columns hide behind it. */
const tableBox = ref<HTMLElement>();
const hasColumnsBehindActions = ref(false);
let tableBoxObserver: ResizeObserver | undefined;

function updateActionsShadow(): void {
    const box = tableBox.value;

    hasColumnsBehindActions.value = box !== undefined && box.scrollWidth - box.clientWidth - box.scrollLeft > 1;
}

watch([records, columns], () => nextTick(updateActionsShadow));

watch(tableBox, (box) => {
    tableBoxObserver?.disconnect();

    if (box) {
        tableBoxObserver = new ResizeObserver(updateActionsShadow);
        tableBoxObserver.observe(box);
    }
});

const isAttachable = computed(() => props.field.meta.attachable === true);
const isDetachable = computed(() => props.field.meta.detachable === true);
const parentResource = useResource(() => props.parentUriKey);
const parentName = computed(() => parentResource.value?.singular_label.toLowerCase() ?? '');

/** Options also carry the plain title, because `title` may say which parent the record moves from. */
const attachOptions = ref<(FieldOption & { record_title?: string })[]>([]);
const attachHasMore = ref(false);
const isLoadingOptions = ref(false);
const isAttaching = ref(false);
const attachError = ref<string | null>(null);
const attachSelectKey = ref(0);
const recordToDetach = ref<AdminRecord | null>(null);
const isDetaching = ref(false);

let optionsTimer: number | undefined;
let optionsSearch = '';
let optionsPage = 1;
let latestOptionsRequest = 0;

const attachSelectOptions = computed(() => attachOptions.value.map((option) => ({ value: option.id, label: option.title })));

/** Only the latest request applies, as in the relationship dropdowns. */
async function loadAttachOptions(search: string, targetPage: number): Promise<void> {
    const requestNumber = ++latestOptionsRequest;

    isLoadingOptions.value = true;

    try {
        const result = await api.attachableRecords(props.parentUriKey, props.parentId, props.field.attribute, search, targetPage);

        if (requestNumber !== latestOptionsRequest) {
            return;
        }

        const knownIds = new Set(targetPage === 1 ? [] : attachOptions.value.map((option) => option.id));

        attachOptions.value = targetPage === 1 ? result.options : [...attachOptions.value, ...result.options.filter((option) => !knownIds.has(option.id))];
        attachHasMore.value = result.hasMore;
        optionsSearch = search;
        optionsPage = targetPage;
    } catch (error) {
        if (requestNumber === latestOptionsRequest) {
            attachError.value = (error as ApiError).message;
        }
    } finally {
        if (requestNumber === latestOptionsRequest) {
            isLoadingOptions.value = false;
        }
    }
}

function onAttachSearch(search: string): void {
    window.clearTimeout(optionsTimer);
    optionsTimer = window.setTimeout(() => loadAttachOptions(search, 1), 300);
}

/**
 * Add the chosen record, then reload both the list and the options, because the record moved.
 */
async function attach(value: string | number | null | (string | number)[]): Promise<void> {
    if (value === null || Array.isArray(value)) {
        return;
    }

    const chosen = attachOptions.value.find((option) => String(option.id) === String(value));
    const title = chosen?.record_title ?? chosen?.title ?? String(value);

    isAttaching.value = true;
    attachError.value = null;

    try {
        await api.attachRecord(props.parentUriKey, props.parentId, props.field.attribute, value);
        showNotice(t('attached', { title }));
        attachSelectKey.value++;
        page.value = 1;
        await Promise.all([load(), loadAttachOptions('', 1)]);
    } catch (error) {
        attachError.value = (error as ApiError).message;
    } finally {
        isAttaching.value = false;
    }
}

async function detach(): Promise<void> {
    if (!recordToDetach.value) {
        return;
    }

    const record = recordToDetach.value;

    isDetaching.value = true;

    try {
        await api.detachRecord(props.parentUriKey, props.parentId, props.field.attribute, record.id);
        showNotice(t('detached', { title: record.title }));
        recordToDetach.value = null;

        if (records.value && records.value.data.length === 1 && page.value > 1) {
            page.value--;
        }

        await Promise.all([load(), isAttachable.value ? loadAttachOptions('', 1) : Promise.resolve()]);
    } catch (error) {
        recordToDetach.value = null;
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDetaching.value = false;
    }
}

/**
 * The related create form starts with this parent chosen, and saving returns here through the browser history.
 */
/** A MorphMany's inverse is a MorphTo field, which starts with the parent's type as well as its key. */
const inverseType = computed(() => (typeof props.field.meta.inverse_type === 'string' ? props.field.meta.inverse_type : null));
const createLink = computed(() => {
    const inverse = inverseAttribute.value;

    if (inverse === null || props.parentKey === null || props.parentKey === undefined) {
        return { name: 'records.create', params: { resource: relatedUriKey.value }, query: {} };
    }

    const fill = inverseType.value !== null
        ? { [`fill[${inverse}][type]`]: inverseType.value, [`fill[${inverse}][id]`]: String(props.parentKey) }
        : { [`fill[${inverse}]`]: String(props.parentKey) };

    return { name: 'records.create', params: { resource: relatedUriKey.value }, query: { ...fill, [`label[${inverse}]`]: props.parentTitle } };
});

/** Only the latest request applies, so a slow page cannot replace a newer search. */
async function load(): Promise<void> {
    if (!related.value) {
        return;
    }

    const requestNumber = ++latestRequest;
    const query = new URLSearchParams({ page: String(page.value), ...(searchTerm.value.trim() ? { search: searchTerm.value.trim() } : {}) });

    isLoading.value = true;

    try {
        const result = await api.relatedRecords(props.parentUriKey, props.parentId, props.field.attribute, query);

        if (requestNumber === latestRequest) {
            records.value = result;
            loadError.value = null;
        }
    } catch (error) {
        if (requestNumber === latestRequest) {
            loadError.value = (error as ApiError).message;
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

function onSearchInput(): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        page.value = 1;
        load();
    }, 300);
}

function goToPage(target: number): void {
    page.value = target;
    load();
}

watch(() => [props.parentUriKey, props.parentId, relatedUriKey.value, related.value !== undefined], load, { immediate: true });

watch(
    () => [props.parentId, isAttachable.value, related.value !== undefined],
    () => {
        if (isAttachable.value && related.value) {
            loadAttachOptions('', 1);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    window.clearTimeout(searchTimer);
    window.clearTimeout(optionsTimer);
    tableBoxObserver?.disconnect();
});
</script>

<template>
    <section v-if="related" class="mt-5" :aria-labelledby="headingId" data-related-records>
        <!-- The heading wraps above the toolbar on phones. The toolbar itself always stays on one line. -->
        <div class="mb-2 flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
            <h2 :id="headingId" class="flex flex-none items-center gap-2 text-xs font-semibold tracking-wider text-muted uppercase">
                {{ field.label }}
                <span v-if="records" class="rounded bg-raised px-2 py-0.5 text-xs font-medium text-muted ring-1 ring-line">{{ records.meta.total }}</span>
            </h2>
            <div class="flex min-w-0 items-stretch gap-2" data-related-toolbar>
                <div v-if="related.searchable" class="relative min-w-0 flex-1 lg:w-56 lg:flex-none">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                    <label class="sr-only" :for="`${headingId}-search`">{{ t('search_named', { name: related.label.toLowerCase() }) }}</label>
                    <input
                        :id="`${headingId}-search`"
                        v-model="searchTerm"
                        type="search"
                        :placeholder="t('search_named', { name: related.label.toLowerCase() })"
                        class="h-full w-full rounded-md border border-transparent bg-surface py-2 pr-3 pl-8 text-sm text-ink shadow-control placeholder:text-muted"
                        @input="onSearchInput"
                    />
                </div>
                <div v-if="isAttachable" class="min-w-0 flex-1 lg:w-72 lg:flex-none" data-related-attach>
                    <label class="sr-only" :for="`${headingId}-attach`">{{ t('attach_existing', { name: related.singular_label.toLowerCase() }) }}</label>
                    <AppSelect
                        :key="attachSelectKey"
                        :model-value="null"
                        :options="attachSelectOptions"
                        :placeholder="t('attach_existing', { name: related.singular_label.toLowerCase() })"
                        :input-id="`${headingId}-attach`"
                        :disabled="isAttaching"
                        :loading="isLoadingOptions"
                        :has-more="attachHasMore"
                        :clearable="false"
                        borderless
                        remote
                        @update:model-value="attach"
                        @search="onAttachSearch"
                        @load-more="loadAttachOptions(optionsSearch, optionsPage + 1)"
                    />
                </div>
                <RouterLink
                    v-if="related.abilities.create && field.meta.creatable !== false"
                    :to="createLink"
                    class="inline-flex flex-none items-center gap-1.5 rounded-md border border-transparent bg-surface px-2.5 py-2 text-sm font-medium whitespace-nowrap text-ink shadow-control hover:bg-raised sm:px-3"
                    :title="t('create_named', { name: related.singular_label.toLowerCase() })"
                    data-related-create
                >
                    <Plus class="size-4" aria-hidden="true" />
                    <span class="sr-only sm:not-sr-only">{{ t('create_named', { name: related.singular_label.toLowerCase() }) }}</span>
                </RouterLink>
            </div>
        </div>

        <p v-if="attachError" role="alert" class="mb-2 rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ attachError }}</p>

        <p v-if="loadError" role="alert" class="rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ loadError }}</p>

        <!-- relative, so screen-reader-only text in cells stays inside the scroll box instead of widening the page. -->
        <div v-else ref="tableBox" class="relative overflow-x-auto rounded-lg bg-surface shadow-card" @scroll.passive="updateActionsShadow">
            <table class="w-full text-left text-sm" :aria-busy="isLoading" :aria-labelledby="headingId">
                <thead class="border-b border-line bg-raised text-[0.6875rem] font-semibold tracking-wider text-muted uppercase">
                    <tr>
                        <th v-for="column in columns" :key="column.attribute" scope="col" class="px-4 py-2.5 font-medium whitespace-nowrap">{{ column.label }}</th>
                        <th scope="col" class="admin-actions-cell w-28 min-w-28 max-w-28 bg-raised px-2 py-2.5" :class="{ 'has-edge-shadow': hasColumnsBehindActions }"><span class="sr-only">{{ t('actions') }}</span></th>
                    </tr>
                </thead>
                <tbody v-if="records?.data.length" class="divide-y divide-line-soft">
                    <tr v-for="record in records.data" :key="record.id" class="group hover:bg-raised">
                        <td v-for="(column, columnIndex) in columns" :key="column.attribute" class="max-w-xs truncate px-4 py-2.5">
                            <RouterLink
                                v-if="columnIndex === 0 && record.abilities.view"
                                :to="{ name: 'records.show', params: { resource: relatedUriKey, id: record.id } }"
                                class="font-medium text-ink hover:text-accent"
                            >
                                <component :is="resolveField(column.component)" :field="column" mode="index" :model-value="displayedValue(column, record.fields[column.attribute])" :display-value="record.labels[column.attribute]" />
                            </RouterLink>
                            <component :is="resolveField(column.component)" v-else :field="column" mode="index" :model-value="displayedValue(column, record.fields[column.attribute])" :display-value="record.labels[column.attribute]" />
                        </td>
                        <td class="admin-actions-cell w-28 min-w-28 max-w-28 bg-surface px-2 py-1 text-right whitespace-nowrap group-hover:bg-raised" :class="{ 'has-edge-shadow': hasColumnsBehindActions }">
                            <RouterLink
                                v-if="record.abilities.view"
                                :to="{ name: 'records.show', params: { resource: relatedUriKey, id: record.id } }"
                                class="inline-flex rounded-md p-1.5 text-muted hover:bg-line hover:text-ink"
                                :aria-label="t('view_record', { title: record.title })"
                                :title="t('view')"
                            >
                                <Eye class="size-4" aria-hidden="true" />
                            </RouterLink>
                            <RouterLink
                                v-if="record.abilities.update"
                                :to="{ name: 'records.edit', params: { resource: relatedUriKey, id: record.id } }"
                                class="inline-flex rounded-md p-1.5 text-muted hover:bg-accent-soft hover:text-accent"
                                :aria-label="t('edit_record', { title: record.title })"
                                :title="t('edit')"
                            >
                                <Pencil class="size-4" aria-hidden="true" />
                            </RouterLink>
                            <button
                                v-if="isDetachable && record.abilities.update"
                                type="button"
                                data-related-detach
                                class="inline-flex rounded-md p-1.5 text-muted hover:bg-danger-soft hover:text-danger"
                                :aria-label="t('detach_record', { title: record.title, parent: parentName })"
                                :title="t('detach')"
                                @click="recordToDetach = record"
                            >
                                <Unlink class="size-4" aria-hidden="true" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="records && records.data.length === 0" class="px-4 py-6 text-center text-sm text-muted">
                <template v-if="searchTerm.trim()">{{ t('no_search_results', { name: related.label.toLowerCase() }) }}</template>
                <template v-else>{{ t('no_records', { name: related.label.toLowerCase() }) }}</template>
            </p>
            <p v-else-if="!records" class="px-4 py-6 text-center text-sm text-muted" role="status">{{ t('loading_named', { name: related.label.toLowerCase() }) }}</p>
        </div>

        <nav v-if="records && records.meta.last_page > 1" class="mt-2 flex items-center justify-between gap-2 text-sm text-muted" :aria-label="t('pagination_named', { name: field.label.toLowerCase() })">
            <p>{{ t('showing', { from: records.meta.from, to: records.meta.to, total: records.meta.total }) }}</p>
            <div class="flex items-center gap-1">
                <button
                    type="button"
                    class="inline-flex cursor-pointer rounded-md p-1.5 text-ink hover:bg-surface disabled:pointer-events-none disabled:opacity-40"
                    :disabled="records.meta.current_page <= 1 || isLoading"
                    :aria-label="t('previous')"
                    :title="t('previous')"
                    @click="goToPage(records.meta.current_page - 1)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                </button>
                <span class="px-1">{{ t('page_of', { page: records.meta.current_page, pages: records.meta.last_page }) }}</span>
                <button
                    type="button"
                    class="inline-flex cursor-pointer rounded-md p-1.5 text-ink hover:bg-surface disabled:pointer-events-none disabled:opacity-40"
                    :disabled="records.meta.current_page >= records.meta.last_page || isLoading"
                    :aria-label="t('next')"
                    :title="t('next')"
                    @click="goToPage(records.meta.current_page + 1)"
                >
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </div>
        </nav>

        <ConfirmDialog
            :open="recordToDetach !== null"
            :title="t('detach_heading', { name: related.singular_label.toLowerCase() })"
            :confirm-label="t('detach')"
            :busy="isDetaching"
            @cancel="recordToDetach = null"
            @confirm="detach"
        >
            {{ t('detach_body', { title: recordToDetach?.title ?? '', parent: parentTitle }) }}
        </ConfirmDialog>
    </section>
</template>
