<script setup lang="ts">
import { ArchiveRestore, ArrowDown, ArrowLeft, ArrowUp, ChevronDown, ChevronLeft, ChevronRight, ChevronsUpDown, ChevronUp, Eye, FunnelX, GripVertical, Pencil, Search, SlidersHorizontal, Trash2, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AppActions from '@/components/AppActions.vue';
import AppButton from '@/components/AppButton.vue';
import AppCheckbox from '@/components/AppCheckbox.vue';
import AppSelect from '@/components/AppSelect.vue';
import AppSlot from '@/components/AppSlot.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InlineEditPopover from '@/components/InlineEditPopover.vue';
import { resolveField } from '@/fields/registry';
import { resolveFilter } from '@/filters/registry';
import { api, ApiError } from '@/lib/api';
import { displayedValue } from '@/lib/content';
import { useDuplicate } from '@/lib/duplicate';
import { appendFilters, readFilters, toFilterValue, withFilter, withoutFilters } from '@/lib/filters';
import { t } from '@/lib/i18n';
import { pageNumbers, rememberedPerPage, rememberPerPage } from '@/lib/pagination';
import { resolvePart } from '@/lib/parts';
import { useRowReorder } from '@/lib/reorder';
import { hiddenKeys, rememberCollapsed, rememberedCollapsed, TREE_INDENT_REM, useTreeReorder } from '@/lib/tree';
import { showNotice, useResource } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import IndexHeaderPart from '@/parts/IndexHeaderPart.vue';
import type { ActionDefinition, ActionResult, AdminRecord, BulkActionDefinition, FieldDefinition, FilterDefinition, FilterValue, PaginatedRecords } from '@/types';

const route = useRoute();
const router = useRouter();
const uriKey = computed(() => String(route.params.resource));
const resource = useResource(() => uriKey.value);

const records = ref<PaginatedRecords | null>(null);
const isLoading = ref(true);
const showsSkeleton = ref(true);
const indexHeader = resolvePart('index-header', IndexHeaderPart);
const loadError = ref<string | null>(null);
const searchTerm = ref('');
const recordToDelete = ref<AdminRecord | null>(null);
const isDeleting = ref(false);
const recordToForceDelete = ref<AdminRecord | null>(null);
const isConfirmingEmptyBin = ref(false);
const restoringIds = ref<(string | number)[]>([]);
const editingCell = ref<{ record: AdminRecord; column: FieldDefinition; anchor: HTMLElement } | null>(null);
const savingCells = ref<string[]>([]);
const showsFilters = ref(false);
/** Keys of the rows selected for a bulk action, on the current page only. */
const selectedIds = ref<(string | number)[]>([]);

const searchInput = ref<HTMLInputElement>();
const tableBox = ref<HTMLElement>();
const hasColumnsBehindActions = ref(false);

let latestRequest = 0;
let loadedUriKey: string | null = null;
let skeletonTimer: number | undefined;
let tableBoxObserver: ResizeObserver | undefined;
let searchTimer: number | undefined;

const columns = computed(() => resource.value?.columns ?? []);
const sortAttribute = computed(() => route.query.sort as string | undefined);
const sortDirection = computed(() => (route.query.direction === 'desc' ? 'desc' : 'asc'));
const skeletonWidths = ['w-3/4', 'w-1/2', 'w-2/3', 'w-2/5', 'w-3/5'];
const perPageOptions = computed(() => resource.value?.per_page_options ?? []);
/** The page size: the URL's, then this browser's last choice for the resource, then the resource's default. */
const perPage = computed(() => {
    const defaultSize = resource.value?.per_page ?? 25;

    for (const size of [Number(route.query.per_page), rememberedPerPage(uriKey.value)]) {
        if (size !== null && perPageOptions.value.includes(size)) {
            return size;
        }
    }

    return defaultSize;
});
const perPageSelectOptions = computed(() => perPageOptions.value.map((size) => ({ value: size, label: String(size) })));
/** Choosing a size is pointless when every record fits on the smallest page. */
const showsPerPage = computed(() => perPageOptions.value.length > 1 && (records.value?.meta.total ?? 0) > Math.min(...perPageOptions.value));
const skeletonRowCount = computed(() => records.value?.data.length || Math.min(perPage.value, 10));
const hasSearch = computed(() => Boolean(route.query.search));
const filters = computed(() => resource.value?.filters ?? []);
const urlFilters = computed(() => readFilters(route.query));
const activeFilters = computed(() => records.value?.filters ?? {});
const activeFilterKeys = computed(() => filters.value.map((filter) => filter.key).filter((key) => key in activeFilters.value));

/** Changes to any filter key reload the list, like the other query parameters. */
const filterQuerySignature = computed(() => JSON.stringify(urlFilters.value));
const duplicating = useDuplicate(resource);
const { pendingRecord: recordToDuplicate, isDuplicating } = duplicating;

/** Below the sm breakpoint the row's own buttons move into its menu, so the actions column leaves room for the data. */
const phoneLayout = window.matchMedia('(max-width: 39.98rem)');
const isPhone = ref(phoneLayout.matches);
const onPhoneLayoutChange = (event: MediaQueryListEvent): void => {
    isPhone.value = event.matches;
};
phoneLayout.addEventListener('change', onPhoneLayoutChange);

/**
 * The row's "more" menu: View and Edit on phones, its custom actions, then History and Duplicate when the record
 * allows them, and Delete on phones, which the menu sets apart.
 */
function rowActions(record: AdminRecord): ActionDefinition[] {
    const item = (key: string, label: string, icon: string, handler: () => void, destructive = false): ActionDefinition => ({ key, label, icon, confirm: null, destructive, url: null, new_tab: false, handler });
    const onPhone = isPhone.value && !isRecycleBin.value;

    return [
        ...(onPhone && record.abilities.view ? [item('__view', t('view'), 'eye', () => void router.push({ name: 'records.show', params: { resource: uriKey.value, id: record.id } }))] : []),
        ...(onPhone && record.abilities.update ? [item('__edit', t('edit'), 'pencil', () => void router.push({ name: 'records.edit', params: { resource: uriKey.value, id: record.id } }))] : []),
        ...(record.actions ?? []),
        ...(rowMover.value.canMoveToPage(record, -1) ? [item('__previous_page', t('reorder_previous_page'), 'arrow-up', () => void rowMover.value.moveToPage(record, -1))] : []),
        ...(rowMover.value.canMoveToPage(record, 1) ? [item('__next_page', t('reorder_next_page'), 'arrow-down', () => void rowMover.value.moveToPage(record, 1))] : []),
        ...(isTree.value && treeReorder.canMoveToTop(record) ? [item('__top_level', t('reorder_top_level'), 'arrow-left-to-line', () => void treeReorder.moveToTop(record))] : []),
        ...(record.abilities.audit ? [item('__history', t('audit_heading'), 'history', () => void router.push({ name: 'records.history', params: { resource: uriKey.value, id: record.id } }))] : []),
        ...(record.abilities.duplicate ? [item('__duplicate', t('duplicate'), 'copy', () => duplicating.start(record))] : []),
        ...(onPhone && record.abilities.delete ? [item('__delete', t('delete'), 'trash', () => (recordToDelete.value = record), true)] : []),
    ];
}

/** Each row button is 1.75rem: a 1rem icon with 0.375rem padding. The cell adds 0.5rem on each side. */
const ROW_BUTTON_REM = 1.75;
const ACTIONS_CELL_PADDING_REM = 1;

/** The buttons a row shows in its actions cell, as the template draws them: its own buttons and the menu, or only the menu on phones. */
function rowButtonCount(record: AdminRecord): number {
    const hasMenu = rowActions(record).length > 0 ? 1 : 0;

    if (isPhone.value && !isRecycleBin.value) {
        return hasMenu;
    }

    const { view, update, delete: remove, restore, force_delete: forceDelete } = record.abilities;

    return [view, update, remove, restore, forceDelete].filter(Boolean).length + hasMenu;
}

/**
 * The actions column fits the row with the most buttons on the page, so every row lines up with no empty space
 * before the first button. Before the first page loads, it allows the usual three buttons and the menu.
 */
const actionsCellWidth = computed(() => {
    const rows = records.value?.data ?? [];
    const fallback = isPhone.value && !isRecycleBin.value ? 1 : 4;
    const buttons = rows.length > 0 ? Math.max(1, ...rows.map(rowButtonCount)) : fallback;
    const width = `${buttons * ROW_BUTTON_REM + ACTIONS_CELL_PADDING_REM}rem`;

    return { width, minWidth: width, maxWidth: width };
});
/** Rows get checkboxes only when the resource declares bulk actions. */
const bulkActions = computed<BulkActionDefinition[]>(() => resource.value?.bulk_actions ?? []);
/** The recycle bin lists only deleted records. Bulk actions never apply to them, so rows cannot be selected there. */
const isRecycleBin = computed(() => resource.value?.soft_deletes === true && route.query.trashed === '1');
const selectsRows = computed(() => bulkActions.value.length > 0 && !isRecycleBin.value);
/** Offered when a listed deleted record may be deleted permanently. The server checks every record again. */
const canEmptyRecycleBin = computed(() => isRecycleBin.value && (records.value?.data.some((record) => record.abilities.force_delete) ?? false));
const pageIds = computed(() => records.value?.data.map((record) => record.id) ?? []);
const selectedRecords = computed(() => records.value?.data.filter((record) => selectedIds.value.includes(record.id)) ?? []);
const allSelected = computed(() => pageIds.value.length > 0 && selectedIds.value.length === pageIds.value.length);
/** Only actions every selected row allows are offered, because the server refuses the whole selection otherwise. */
const allowedBulkActions = computed(() => bulkActions.value.filter((action) => selectedRecords.value.every((record) => record.abilities[action.ability])));
const pages = computed(() => (records.value ? pageNumbers(records.value.meta.current_page, records.value.meta.last_page) : []));

/** Rows can be dragged into order only as the list shows that order: not sorted, searched, filtered, or in the recycle bin. */
const showsReorder = computed(() => resource.value?.reorder === true && !isRecycleBin.value);
/** The list shows the manual order: no sort, search or filter. */
const showsManualOrder = computed(() => showsReorder.value && !sortAttribute.value && !hasSearch.value && activeFilterKeys.value.length === 0);
/** The page shows a nested resource's tree: its top level records, each followed by everything under it. */
const isTree = computed(() => records.value?.tree === true);
/** A nested resource asks for its tree whenever the list may show the manual order. The server checks the filters, including defaults. */
const requestsTree = computed(() => Boolean(resource.value?.tree) && !isRecycleBin.value && !sortAttribute.value && !hasSearch.value);
/** The keys of the tree's rows collapsed in this browser. */
const collapsedIds = ref<Set<string>>(new Set());
const hiddenIds = computed(() => (isTree.value ? hiddenKeys(records.value?.data ?? [], collapsedIds.value) : new Set<string>()));
/** The rows the table draws: every row, less those under a collapsed row of the tree. */
const visibleRecords = computed(() => (records.value?.data ?? []).filter((record) => !hiddenIds.value.has(String(record.id))));
/** A nested resource is dragged only as its tree, never as a flat page. */
const canReorder = computed(() => showsManualOrder.value && (isTree.value || !resource.value?.tree) && (records.value?.data.length ?? 0) > 1);
const reorderPaging = {
    canMove: (record: AdminRecord) => showsManualOrder.value && record.abilities.update,
    current: () => records.value?.meta.current_page ?? 1,
    last: () => records.value?.meta.last_page ?? 1,
    query: () => recordsQuery.value,
    show: showPage,
};
const reorder = useRowReorder(
    () => uriKey.value,
    computed(() => records.value?.data),
    (record) => canReorder.value && record.abilities.update,
    reorderPaging,
);
const treeReorder = useTreeReorder(
    () => uriKey.value,
    computed(() => records.value?.data),
    () => visibleRecords.value,
    (record) => canReorder.value && record.abilities.update,
    () => resource.value?.tree?.max_depth ?? null,
    (parent) => setCollapsed(parent, false),
    reorderPaging,
);
/** Whichever moves this page's rows: the tree's, or the flat list's. */
const rowMover = computed(() => (isTree.value ? treeReorder : reorder));

function setCollapsed(id: string | number, isCollapsed: boolean): void {
    const next = new Set(collapsedIds.value);

    if (isCollapsed) {
        next.add(String(id));
    } else {
        next.delete(String(id));
    }

    collapsedIds.value = next;
    rememberCollapsed(uriKey.value, next);
}

/**
 * A tree row's handle and checkbox are indented with its name, so a row's level shows at its start too. While it is
 * dragged they move left or right with the name, to the level a drop would give it. A transform keeps the columns'
 * widths, and the name is indented by the same amount, so they never overlap.
 */
function treeHandleStyle(record: AdminRecord): Record<string, string> | undefined {
    const depth = treeReorder.displayDepth(record);

    return depth === 0 ? undefined : { transform: `translateX(${depth * TREE_INDENT_REM}rem)` };
}

/** The first column of a tree row: indented by its depth, with room for the button that opens and closes it. */
function treeCellStyle(record: AdminRecord): Record<string, string> {
    return { paddingLeft: `${2.5 + treeReorder.displayDepth(record) * TREE_INDENT_REM}rem` };
}
/** The list's request from the URL: search, sort, page, page size and filters. An export repeats it. */
const listQuery = computed(() => {
    const query = new URLSearchParams();

    for (const name of ['search', 'sort', 'direction', 'page']) {
        const value = route.query[name];

        if (typeof value === 'string' && value !== '') {
            query.set(name, value);
        }
    }

    if (perPage.value !== resource.value?.per_page) {
        query.set('per_page', String(perPage.value));
    }

    appendFilters(route.query, query);

    if (isRecycleBin.value) {
        query.set('trashed', '1');
    }

    return query;
});
/** The list's own request: the list's query, and the tree for a nested resource. */
const recordsQuery = computed(() => {
    const query = new URLSearchParams(listQuery.value);

    if (requestsTree.value) {
        query.set('tree', '1');
    }

    return query;
});

async function loadRecords(): Promise<void> {
    if (!resource.value) {
        return;
    }

    const requestNumber = ++latestRequest;
    isLoading.value = true;
    editingCell.value = null;
    loadError.value = null;

    // Another resource's rows must not show under this one's title.
    if (loadedUriKey !== uriKey.value) {
        loadedUriKey = uriKey.value;
        records.value = null;
        // Keys of different resources can match, so a selection never carries over.
        selectedIds.value = [];
        collapsedIds.value = rememberedCollapsed(uriKey.value);
    }

    // Existing rows stay briefly, so a fast change does not flash the skeleton.
    window.clearTimeout(skeletonTimer);

    if (records.value) {
        skeletonTimer = window.setTimeout(() => {
            showsSkeleton.value = true;
        }, 150);
    } else {
        showsSkeleton.value = true;
    }

    try {
        const response = await api.records(uriKey.value, recordsQuery.value);

        if (requestNumber === latestRequest) {
            records.value = response;
            // Rows that left the page, such as after a page change or a delete, are no longer selected.
            selectedIds.value = selectedIds.value.filter((id) => response.data.some((record) => record.id === id));
        }
    } catch (error) {
        if (requestNumber === latestRequest) {
            records.value = null;
            loadError.value = (error as ApiError).message;
        }
    } finally {
        if (requestNumber === latestRequest) {
            window.clearTimeout(skeletonTimer);
            isLoading.value = false;
            showsSkeleton.value = false;
        }
    }
}

/**
 * Show the actions column's shadow while columns are hidden behind it.
 */
function updateActionsShadow(): void {
    const box = tableBox.value;

    hasColumnsBehindActions.value = box !== undefined && box.scrollWidth - box.clientWidth - box.scrollLeft > 1;
}

/**
 * Open or leave the recycle bin from page 1. It is a new history entry, so the browser's Back button leaves it.
 */
function toggleRecycleBin(): void {
    selectedIds.value = [];
    router.push({ query: { ...route.query, trashed: isRecycleBin.value ? undefined : '1', page: undefined } });
}

function updateQuery(changes: Record<string, string | undefined>): void {
    router.replace({ query: { ...route.query, ...changes } });
}

/**
 * Show a new page size from the first page. The choice is kept per resource in this browser, and in the URL unless it is the default.
 */
function choosePerPage(size: string | number | null | (string | number)[]): void {
    if (!resource.value || typeof size !== 'number' || size === perPage.value) {
        return;
    }

    rememberPerPage(uriKey.value, size);
    router.replace({ query: { ...route.query, per_page: size === resource.value.per_page ? undefined : String(size), page: undefined } });
}

function toggleSelected(record: AdminRecord): void {
    selectedIds.value = selectedIds.value.includes(record.id) ? selectedIds.value.filter((id) => id !== record.id) : [...selectedIds.value, record.id];
}

function toggleAllSelected(): void {
    selectedIds.value = allSelected.value ? [] : [...pageIds.value];
}

/**
 * A bulk action that changed records reloads the list and clears the selection. A download keeps it.
 */
function onBulkActionDone(_action: ActionDefinition, result: ActionResult): void {
    if (result.type !== 'download') {
        selectedIds.value = [];
        loadRecords();
    }
}

function goToPage(page: number): void {
    void showPage(page);
}

/** Open a page and wait until its rows have loaded, for a record moved there. */
async function showPage(page: number): Promise<void> {
    await router.push({ query: { ...route.query, page: page === 1 ? undefined : String(page) } });
    await nextTick();

    if (isLoading.value) {
        await new Promise<void>((resolve) => {
            const stop = watch(isLoading, (loading) => {
                if (!loading) {
                    stop();
                    resolve();
                }
            });
        });
    }
}

function onSearchInput(): void {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        updateQuery({ search: searchTerm.value || undefined, page: undefined });
    }, 300);
}

/**
 * Clears at once, without the typing delay, and keeps focus in the box so people can type a new search.
 */
function clearSearch(): void {
    window.clearTimeout(searchTimer);
    searchTerm.value = '';
    updateQuery({ search: undefined, page: undefined });
    searchInput.value?.focus();
}

function sortBy(field: FieldDefinition): void {
    const isSameColumn = sortAttribute.value === field.attribute;

    updateQuery({
        sort: field.attribute,
        direction: isSameColumn && sortDirection.value === 'asc' ? 'desc' : 'asc',
        page: undefined,
    });
}

function ariaSort(field: FieldDefinition): 'ascending' | 'descending' | undefined {
    if (sortAttribute.value !== field.attribute) {
        return undefined;
    }

    return sortDirection.value === 'asc' ? 'ascending' : 'descending';
}

/**
 * A control shows the URL's value, or the value the server applied, such as a default the URL does not name.
 */
function filterValue(filter: FilterDefinition): FilterValue {
    if (filter.key in urlFilters.value) {
        return urlFilters.value[filter.key];
    }

    return toFilterValue(activeFilters.value[filter.key]?.value);
}

/**
 * Filters with a default keep an empty key when cleared, so the default stays off.
 */
function setFilter(filter: FilterDefinition, value: FilterValue): void {
    const hasDefault = filter.default !== null && filter.default !== undefined;

    router.replace({ query: { ...withFilter(route.query, filter.key, value, hasDefault), page: undefined } });
}

function filterLabel(key: string): string {
    return filters.value.find((filter) => filter.key === key)?.label ?? key;
}

function removeFilter(key: string): void {
    const filter = filters.value.find((candidate) => candidate.key === key);

    if (filter) {
        setFilter(filter, null);
    }
}

function clearFilters(): void {
    let query = withoutFilters(route.query);

    for (const filter of filters.value.filter((candidate) => candidate.default !== null && candidate.default !== undefined)) {
        query = { ...query, [`filters[${filter.key}]`]: '' };
    }

    router.replace({ query: { ...query, page: undefined } });
}

const cellKey = (record: AdminRecord, column: FieldDefinition): string => `${record.id}:${column.attribute}`;
const canEditInline = (record: AdminRecord, column: FieldDefinition): boolean =>
    column.inline_editable === true && record.abilities.update && !(record.hidden ?? []).includes(column.attribute);
const isEditingCell = (record: AdminRecord, column: FieldDefinition): boolean =>
    editingCell.value !== null && cellKey(editingCell.value.record, editingCell.value.column) === cellKey(record, column);

/**
 * A switch saves on click, with no editor, when both the column and the field that writes it are booleans.
 */
function togglesInline(column: FieldDefinition): boolean {
    const field = resource.value?.fields.find((candidate) => candidate.attribute === column.attribute);

    return column.component === 'boolean' && field?.component === 'boolean';
}

function openInlineEditor(record: AdminRecord, column: FieldDefinition, event: MouseEvent): void {
    editingCell.value = isEditingCell(record, column) ? null : { record, column, anchor: event.currentTarget as HTMLElement };
}

/**
 * Focus returns to the cell. The saved row is re-rendered, so the cell is found again by its key.
 */
async function closeInlineEditor(): Promise<void> {
    const editing = editingCell.value;

    editingCell.value = null;

    if (editing) {
        await nextTick();
        document.querySelector<HTMLElement>(`[data-inline-cell="${CSS.escape(cellKey(editing.record, editing.column))}"]`)?.focus();
    }
}

function replaceRecord(updated: AdminRecord): void {
    const index = records.value?.data.findIndex((record) => String(record.id) === String(updated.id)) ?? -1;

    if (records.value && index >= 0) {
        records.value.data[index] = updated;
    }
}

function onInlineSaved(updated: AdminRecord): void {
    const column = editingCell.value?.column;

    replaceRecord(updated);
    showNotice(t('inline_saved', { field: column?.label ?? '', title: updated.title }));
    closeInlineEditor();
}

async function toggleInline(record: AdminRecord, column: FieldDefinition): Promise<void> {
    const key = cellKey(record, column);

    if (savingCells.value.includes(key)) {
        return;
    }

    savingCells.value = [...savingCells.value, key];

    try {
        const updated = await api.updateInline(uriKey.value, record.id, column.attribute, !record.fields[column.attribute]);

        replaceRecord(updated);
        showNotice(t('inline_saved', { field: column.label, title: updated.title }));
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        savingCells.value = savingCells.value.filter((savingKey) => savingKey !== key);
    }
}

async function deleteRecord(): Promise<void> {
    if (!recordToDelete.value) {
        return;
    }

    isDeleting.value = true;

    try {
        await api.deleteRecord(uriKey.value, recordToDelete.value.id);
        showNotice(t('deleted', { title: recordToDelete.value.title }));
        recordToDelete.value = null;
        await loadRecords();
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
        recordToDelete.value = null;
    } finally {
        isDeleting.value = false;
    }
}

/**
 * Bring a soft deleted record back. The list reloads, because the row may no longer match the trashed filter.
 */
async function restoreRecord(record: AdminRecord): Promise<void> {
    if (restoringIds.value.includes(record.id)) {
        return;
    }

    restoringIds.value = [...restoringIds.value, record.id];

    try {
        showNotice((await api.restoreRecord(uriKey.value, record.id)).message);
        await loadRecords();
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        restoringIds.value = restoringIds.value.filter((id) => id !== record.id);
    }
}

async function emptyRecycleBin(): Promise<void> {
    isDeleting.value = true;

    try {
        showNotice((await api.emptyRecycleBin(uriKey.value)).message);
        await loadRecords();
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDeleting.value = false;
        isConfirmingEmptyBin.value = false;
    }
}

async function forceDeleteRecord(): Promise<void> {
    if (!recordToForceDelete.value) {
        return;
    }

    isDeleting.value = true;

    try {
        await api.forceDeleteRecord(uriKey.value, recordToForceDelete.value.id);
        showNotice(t('force_deleted', { title: recordToForceDelete.value.title }));
        recordToForceDelete.value = null;
        await loadRecords();
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
        recordToForceDelete.value = null;
    } finally {
        isDeleting.value = false;
    }
}

watch(
    () => route.query.search,
    (search) => {
        searchTerm.value = typeof search === 'string' ? search : '';
    },
    { immediate: true },
);

watch(
    () => [uriKey.value, route.query.search, route.query.sort, route.query.direction, route.query.page, route.query.trashed, perPage.value, filterQuerySignature.value],
    loadRecords,
    { immediate: true },
);

watch([records, columns], () => nextTick(updateActionsShadow));

watch(tableBox, (box) => {
    tableBoxObserver?.disconnect();

    if (box) {
        tableBoxObserver = new ResizeObserver(updateActionsShadow);
        tableBoxObserver.observe(box);
    }
});

onMounted(updateActionsShadow);

onBeforeUnmount(() => {
    phoneLayout.removeEventListener('change', onPhoneLayoutChange);
    window.clearTimeout(searchTimer);
    window.clearTimeout(skeletonTimer);
    tableBoxObserver?.disconnect();
});
</script>

<template>
    <NotFoundPage v-if="!resource" />
    <div v-else>
        <component
            :is="indexHeader"
            :resource="resource"
            :total="records?.meta.total ?? null"
            :loading="showsSkeleton"
            :query="listQuery"
            :visible-count="records?.data.length ?? 0"
            @action-done="loadRecords"
        />

        <div v-if="isRecycleBin" class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-raised px-4 py-3" data-recycle-bin>
            <div class="flex min-w-0 items-start gap-3">
                <Trash2 class="mt-0.5 size-5 flex-none text-muted" aria-hidden="true" />
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-ink">{{ t('recycle_bin_named', { name: resource.label.toLowerCase() }) }}</h2>
                    <p class="text-sm text-muted">{{ t('recycle_bin_help', { name: resource.label.toLowerCase() }) }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <AppButton v-if="canEmptyRecycleBin" variant="danger" @click="isConfirmingEmptyBin = true">
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ t('recycle_bin_clear') }}
                </AppButton>
                <AppButton @click="toggleRecycleBin">
                    <ArrowLeft class="size-4" aria-hidden="true" />
                    {{ t('recycle_bin_back', { name: resource.label.toLowerCase() }) }}
                </AppButton>
            </div>
        </div>

        <div v-if="resource.searchable || filters.length > 0 || resource.soft_deletes" class="mt-5 flex flex-wrap items-center gap-2">
            <div v-if="resource.searchable" class="relative min-w-0 flex-1 sm:max-w-sm">
                <label class="sr-only" for="record-search">{{ t('search_named', { name: resource.label.toLowerCase() }) }}</label>
                <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                <input
                    id="record-search"
                    ref="searchInput"
                    v-model="searchTerm"
                    type="search"
                    :placeholder="t('search_named', { name: resource.label.toLowerCase() })"
                    class="w-full rounded-md border border-transparent bg-surface py-2 pr-9 pl-9 text-sm text-ink shadow-control placeholder:text-muted [&::-webkit-search-cancel-button]:appearance-none"
                    @input="onSearchInput"
                />
                <button
                    v-if="searchTerm !== ''"
                    type="button"
                    class="absolute top-1/2 right-1.5 inline-flex -translate-y-1/2 cursor-pointer rounded p-1 text-muted hover:bg-raised hover:text-ink"
                    :aria-label="t('clear_search')"
                    :title="t('clear_search')"
                    @click="clearSearch"
                >
                    <X class="size-4" aria-hidden="true" />
                </button>
            </div>
            <AppButton v-if="filters.length > 0" borderless class="self-stretch" :aria-expanded="showsFilters" aria-controls="record-filters" :title="t('filters')" @click="showsFilters = !showsFilters">
                <SlidersHorizontal class="size-4" aria-hidden="true" />
                <span class="max-sm:sr-only">{{ t('filters') }}</span>
                <span v-if="activeFilterKeys.length > 0" class="rounded bg-accent-soft px-1.5 py-px text-xs font-medium text-accent tabular-nums">
                    {{ activeFilterKeys.length }}
                    <span class="sr-only">{{ t('filter_count', { count: activeFilterKeys.length }) }}</span>
                </span>
            </AppButton>
            <!-- Inside the bin, its own bar has the way back, so only the list shows this button. -->
            <AppButton v-if="resource.soft_deletes && !isRecycleBin" borderless class="self-stretch sm:ml-auto" :title="t('recycle_bin')" @click="toggleRecycleBin">
                <Trash2 class="size-4" aria-hidden="true" />
                <span class="max-sm:sr-only">{{ t('recycle_bin') }}</span>
            </AppButton>
        </div>

        <div
            v-if="filters.length > 0"
            v-show="showsFilters"
            id="record-filters"
            class="mt-3 grid gap-x-4 gap-y-3 rounded-lg bg-surface p-3 shadow-card sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            data-record-filters
        >
            <div v-for="filter in filters" :key="filter.key" class="min-w-0">
                <label :for="`filter-${filter.key}`" class="text-xs font-medium text-muted">{{ filter.label }}</label>
                <div class="mt-1">
                    <component
                        :is="resolveFilter(filter.component)"
                        v-if="resolveFilter(filter.component)"
                        :filter="filter"
                        :model-value="filterValue(filter)"
                        :uri-key="uriKey"
                        :input-id="`filter-${filter.key}`"
                        :value-label="activeFilters[filter.key]?.label ?? null"
                        @update:model-value="setFilter(filter, $event)"
                    />
                    <p v-else class="text-sm text-muted">{{ t('filter_unknown') }}</p>
                </div>
            </div>
        </div>

        <div v-if="activeFilterKeys.length > 0" class="mt-3 flex flex-wrap items-center gap-2">
            <ul class="flex flex-wrap gap-2" :aria-label="t('filters_active')">
                <li v-for="key in activeFilterKeys" :key="key" class="inline-flex max-w-full items-center gap-0.5 rounded bg-accent-soft py-0.5 pl-2 text-xs font-medium text-accent">
                    <span class="truncate">{{ filterLabel(key) }}: {{ activeFilters[key].label ?? '' }}</span>
                    <button
                        type="button"
                        class="cursor-pointer rounded p-0.5 hover:bg-accent hover:text-accent-ink"
                        :aria-label="t('filter_remove', { name: filterLabel(key) })"
                        :title="t('filter_remove', { name: filterLabel(key) })"
                        @click="removeFilter(key)"
                    >
                        <X class="size-3" aria-hidden="true" />
                    </button>
                </li>
            </ul>
            <button
                type="button"
                class="inline-flex cursor-pointer items-center gap-1 rounded border border-line bg-surface px-2 py-px text-xs font-medium text-muted transition-colors hover:border-danger hover:bg-danger-soft hover:text-danger"
                @click="clearFilters"
            >
                <FunnelX class="size-3" aria-hidden="true" />
                {{ t('clear_filters') }}
            </button>
        </div>

        <AppSlot name="index.before-table" :resource="resource" />

        <p v-if="loadError" role="alert" class="mt-4 rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ loadError }}</p>

        <div v-else ref="tableBox" class="relative mt-4 overflow-x-auto rounded-lg bg-surface shadow-card" @scroll.passive="updateActionsShadow">
            <div
                v-if="rowMover.dropPages.value?.previous"
                class="pointer-events-none absolute inset-x-0 top-0 z-20 flex h-9 items-center justify-center gap-1.5 border-2 border-dashed text-xs font-medium"
                :class="rowMover.pageTarget.value === -1 ? 'border-accent bg-accent text-accent-ink' : 'border-accent/60 bg-accent-soft text-accent'"
                aria-hidden="true"
            >
                <ArrowUp class="size-3.5" />{{ t('reorder_drop_page', { page: String(rowMover.dropPages.value.previous) }) }}
            </div>
            <table class="w-full text-left text-sm" :aria-busy="isLoading">
                <thead class="border-b border-line bg-raised text-[0.6875rem] font-semibold tracking-wider text-muted uppercase">
                    <tr>
                        <th v-if="showsReorder" scope="col" class="w-8 py-2.5 pr-0 pl-3"><span class="sr-only">{{ t('reorder_column') }}</span></th>
                        <th v-if="selectsRows" scope="col" class="w-10 py-2.5 pr-1 pl-4">
                            <AppCheckbox
                                class="align-middle"
                                :model-value="allSelected"
                                :indeterminate="selectedIds.length > 0 && !allSelected"
                                :disabled="!records?.data.length"
                                :aria-label="t('select_all_on_page', { name: resource.label.toLowerCase() })"
                                @update:model-value="toggleAllSelected"
                            />
                        </th>
                        <th v-for="field in columns" :key="field.attribute" scope="col" :aria-sort="ariaSort(field)" class="px-4 py-2.5 font-medium whitespace-nowrap">
                            <button v-if="field.sortable" type="button" class="inline-flex cursor-pointer items-center gap-1 font-medium tracking-wider uppercase hover:text-ink" @click="sortBy(field)">
                                {{ field.label }}
                                <ChevronUp v-if="ariaSort(field) === 'ascending'" class="size-3.5 text-accent" aria-hidden="true" />
                                <ChevronDown v-else-if="ariaSort(field) === 'descending'" class="size-3.5 text-accent" aria-hidden="true" />
                                <ChevronsUpDown v-else class="size-3.5 opacity-50" aria-hidden="true" />
                            </button>
                            <template v-else>{{ field.label }}</template>
                        </th>
                        <th scope="col" class="admin-actions-cell bg-raised px-2 py-2.5" :style="actionsCellWidth" :class="{ 'has-edge-shadow': hasColumnsBehindActions }"><span class="sr-only">{{ t('actions') }}</span></th>
                    </tr>
                </thead>
                <tbody v-if="showsSkeleton" class="divide-y divide-line-soft" aria-hidden="true" data-list-skeleton>
                    <tr v-for="row in skeletonRowCount" :key="row">
                        <td v-if="showsReorder" class="py-3.5 pr-0 pl-3"><div class="size-4 animate-pulse rounded bg-line motion-reduce:animate-none" /></td>
                        <td v-if="selectsRows" class="py-3.5 pr-1 pl-4"><div class="size-4 animate-pulse rounded bg-line motion-reduce:animate-none" /></td>
                        <td v-for="(field, columnIndex) in columns" :key="field.attribute" class="px-4 py-3.5">
                            <div class="h-3.5 animate-pulse rounded bg-line motion-reduce:animate-none" :class="skeletonWidths[(row + columnIndex) % skeletonWidths.length]" />
                        </td>
                        <td class="admin-actions-cell bg-surface px-2 py-1" :style="actionsCellWidth">
                            <div class="flex justify-end gap-2.5 px-1.5">
                                <div v-for="action in 3" :key="action" class="size-4 animate-pulse rounded bg-line motion-reduce:animate-none" />
                            </div>
                        </td>
                    </tr>
                </tbody>
                <tbody v-else-if="records?.data.length" class="divide-y divide-line-soft">
                    <tr
                        v-for="record in visibleRecords"
                        :key="record.id"
                        class="group hover:bg-raised"
                        :class="{ 'bg-accent-soft/40': selectedIds.includes(record.id), 'bg-surface shadow-overlay': rowMover.draggingId.value === record.id }"
                        :style="rowMover.rowStyle(record)"
                        :data-tree-depth="isTree ? (record.tree?.depth ?? 0) : undefined"
                    >
                        <td v-if="showsReorder" class="py-2.5 pr-0 pl-3">
                            <button
                                type="button"
                                class="flex touch-none rounded p-1 text-muted aria-disabled:cursor-not-allowed aria-disabled:opacity-40"
                                :style="isTree ? treeHandleStyle(record) : undefined"
                                :class="canReorder && record.abilities.update ? 'cursor-grab hover:bg-line hover:text-ink active:cursor-grabbing' : ''"
                                :data-reorder-handle="record.id"
                                :aria-disabled="!canReorder || !record.abilities.update || rowMover.isSaving.value"
                                :aria-label="t('reorder_handle', { title: record.title })"
                                :title="canReorder ? t(isTree ? 'reorder_tree_hint' : 'reorder_hint') : t('reorder_unavailable')"
                                @pointerdown="rowMover.startDrag(record, $event)"
                                @keydown="rowMover.onHandleKey(record, $event)"
                            >
                                <GripVertical class="size-4" aria-hidden="true" />
                            </button>
                        </td>
                        <td v-if="selectsRows" class="py-2.5 pr-1 pl-4">
                            <AppCheckbox
                                class="align-middle"
                                :style="isTree ? treeHandleStyle(record) : undefined"
                                :model-value="selectedIds.includes(record.id)"
                                :aria-label="t('select_record', { title: record.title })"
                                @update:model-value="toggleSelected(record)"
                            />
                        </td>
                        <td
                            v-for="(field, columnIndex) in columns"
                            :key="field.attribute"
                            class="max-w-xs truncate px-4 py-2.5"
                            :class="{ relative: isTree && columnIndex === 0 }"
                            :style="isTree && columnIndex === 0 ? treeCellStyle(record) : undefined"
                        >
                            <button
                                v-if="isTree && columnIndex === 0 && (record.tree?.children ?? 0) > 0"
                                type="button"
                                class="absolute top-1/2 inline-flex size-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted hover:bg-line hover:text-ink"
                                :style="{ left: `${0.75 + treeReorder.displayDepth(record) * TREE_INDENT_REM}rem` }"
                                :aria-expanded="!collapsedIds.has(String(record.id))"
                                :aria-label="t(collapsedIds.has(String(record.id)) ? 'tree_expand' : 'tree_collapse', { title: record.title })"
                                :title="t(collapsedIds.has(String(record.id)) ? 'tree_expand' : 'tree_collapse', { title: record.title })"
                                :data-tree-toggle="record.id"
                                @click="setCollapsed(record.id, !collapsedIds.has(String(record.id)))"
                            >
                                <ChevronRight class="size-4 transition-transform motion-reduce:transition-none" :class="{ 'rotate-90': !collapsedIds.has(String(record.id)) }" aria-hidden="true" />
                            </button>
                            <div v-if="columnIndex === 0 && record.abilities.view" class="flex min-w-0 items-center gap-1">
                                <RouterLink :to="{ name: 'records.show', params: { resource: uriKey, id: record.id } }" class="min-w-0 truncate font-medium text-ink hover:text-accent">
                                    <component :is="resolveField(field.component)" :field="field" mode="index" :model-value="displayedValue(field, record.fields[field.attribute])" :display-value="record.labels[field.attribute]" />
                                </RouterLink>
                                <button
                                    v-if="canEditInline(record, field)"
                                    type="button"
                                    class="flex-none cursor-pointer rounded p-1 text-muted hover:bg-accent-soft hover:text-accent"
                                    :class="{ 'bg-accent-soft text-accent': isEditingCell(record, field) }"
                                    :data-inline-cell="cellKey(record, field)"
                                    aria-haspopup="dialog"
                                    :aria-expanded="isEditingCell(record, field)"
                                    :aria-label="t('inline_edit', { field: field.label, title: record.title })"
                                    :title="t('inline_edit', { field: field.label, title: record.title })"
                                    @click="openInlineEditor(record, field, $event)"
                                >
                                    <Pencil class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <button
                                v-else-if="canEditInline(record, field) && togglesInline(field)"
                                type="button"
                                role="switch"
                                class="-mx-1 -my-0.5 cursor-pointer rounded px-1 py-0.5 hover:bg-surface hover:ring-1 hover:ring-line disabled:cursor-wait disabled:opacity-60"
                                :data-inline-cell="cellKey(record, field)"
                                :aria-checked="Boolean(record.fields[field.attribute])"
                                :aria-label="t('inline_toggle', { field: field.label, title: record.title })"
                                :disabled="savingCells.includes(cellKey(record, field))"
                                @click="toggleInline(record, field)"
                            >
                                <component :is="resolveField(field.component)" :field="field" mode="index" :model-value="record.fields[field.attribute]" :display-value="record.labels[field.attribute]" />
                            </button>
                            <button
                                v-else-if="canEditInline(record, field)"
                                type="button"
                                class="group/cell -mx-1.5 -my-1 flex max-w-[calc(100%+0.75rem)] min-w-8 cursor-pointer items-center gap-1.5 rounded px-1.5 py-1 text-left hover:bg-surface hover:ring-1 hover:ring-line"
                                :class="{ 'bg-surface ring-1 ring-accent': isEditingCell(record, field) }"
                                :data-inline-cell="cellKey(record, field)"
                                aria-haspopup="dialog"
                                :aria-expanded="isEditingCell(record, field)"
                                @click="openInlineEditor(record, field, $event)"
                            >
                                <span class="min-w-0 truncate">
                                    <component :is="resolveField(field.component)" :field="field" mode="index" :model-value="displayedValue(field, record.fields[field.attribute])" :display-value="record.labels[field.attribute]" />
                                </span>
                                <Pencil class="size-3.5 flex-none text-muted opacity-0 group-hover/cell:opacity-100 group-focus-visible/cell:opacity-100" aria-hidden="true" />
                                <span class="sr-only">{{ t('inline_edit', { field: field.label, title: record.title }) }}</span>
                            </button>
                            <component :is="resolveField(field.component)" v-else :field="field" mode="index" :model-value="displayedValue(field, record.fields[field.attribute])" :display-value="record.labels[field.attribute]" />
                        </td>
                        <td class="admin-actions-cell bg-surface px-2 py-1 text-right whitespace-nowrap group-hover:bg-raised" :style="actionsCellWidth" :class="{ 'has-edge-shadow': hasColumnsBehindActions }">
                            <!-- Phones get these in the row's menu, so the data keeps the width. The recycle bin keeps its buttons. -->
                            <template v-if="!isPhone || isRecycleBin">
                                <RouterLink
                                    v-if="record.abilities.view"
                                    :to="{ name: 'records.show', params: { resource: uriKey, id: record.id } }"
                                    class="inline-flex rounded-md p-1.5 text-muted hover:bg-line hover:text-ink"
                                    :aria-label="t('view_record', { title: record.title })"
                                    :title="t('view')"
                                >
                                    <Eye class="size-4" aria-hidden="true" />
                                </RouterLink>
                                <RouterLink
                                    v-if="record.abilities.update"
                                    :to="{ name: 'records.edit', params: { resource: uriKey, id: record.id } }"
                                    class="inline-flex rounded-md p-1.5 text-muted hover:bg-accent-soft hover:text-accent"
                                    :aria-label="t('edit_record', { title: record.title })"
                                    :title="t('edit')"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                </RouterLink>
                                <button
                                    v-if="record.abilities.delete"
                                    type="button"
                                    class="inline-flex rounded-md p-1.5 text-muted hover:bg-danger-soft hover:text-danger"
                                    :aria-label="t('delete_record', { title: record.title })"
                                    :title="t('delete')"
                                    @click="recordToDelete = record"
                                >
                                    <Trash2 class="size-4" aria-hidden="true" />
                                </button>
                            </template>
                            <button
                                v-if="record.abilities.restore"
                                type="button"
                                class="inline-flex rounded-md p-1.5 text-muted hover:bg-accent-soft hover:text-accent disabled:cursor-wait disabled:opacity-60"
                                :aria-label="t('restore_record', { title: record.title })"
                                :title="t('restore')"
                                :disabled="restoringIds.includes(record.id)"
                                @click="restoreRecord(record)"
                            >
                                <ArchiveRestore class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                v-if="record.abilities.force_delete"
                                type="button"
                                class="inline-flex rounded-md p-1.5 text-muted hover:bg-danger-soft hover:text-danger"
                                :aria-label="t('force_delete_record', { title: record.title })"
                                :title="t('force_delete')"
                                @click="recordToForceDelete = record"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                            </button>
                            <AppActions
                                :actions="rowActions(record)"
                                :uri-key="uriKey"
                                :record-id="record.id"
                                :record-title="record.title"
                                layout="menu"
                                @done="loadRecords"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>

            <p v-if="showsSkeleton" class="sr-only" role="status">{{ t('loading_named', { name: resource.label.toLowerCase() }) }}</p>
            <div v-else-if="!isLoading && !records?.data.length" class="px-4 py-12 text-center text-sm text-muted">
                <template v-if="hasSearch">{{ t('no_search_results', { name: resource.label.toLowerCase() }) }}</template>
                <template v-else-if="activeFilterKeys.length > 0">{{ t('no_filter_results', { name: resource.label.toLowerCase() }) }}</template>
                <template v-else-if="isRecycleBin">{{ t('recycle_bin_empty') }}</template>
                <template v-else>{{ t('no_records', { name: resource.label.toLowerCase() }) }}</template>
            </div>
        </div>

        <nav v-if="records && records.meta.total > 0" class="relative mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-muted" :aria-label="t('pagination')">
            <div
                v-if="rowMover.dropPages.value?.next"
                class="pointer-events-none absolute inset-x-0 -top-3 bottom-0 z-20 flex items-center justify-center gap-1.5 rounded-lg border-2 border-dashed text-xs font-medium"
                :class="rowMover.pageTarget.value === 1 ? 'border-accent bg-accent text-accent-ink' : 'border-accent/60 bg-accent-soft text-accent'"
                aria-hidden="true"
            >
                <ArrowDown class="size-3.5" />{{ t('reorder_drop_page', { page: String(rowMover.dropPages.value.next) }) }}
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <p>{{ t('showing', { from: records.meta.from, to: records.meta.to, total: records.meta.total }) }}</p>
                <div v-if="showsPerPage" class="flex items-center gap-2">
                    <span aria-hidden="true">{{ t('per_page') }}</span>
                    <div class="w-20">
                        <AppSelect :model-value="perPage" :options="perPageSelectOptions" :clearable="false" borderless :aria-label="t('per_page')" @update:model-value="choosePerPage" />
                    </div>
                </div>
            </div>
            <div v-if="records.meta.last_page > 1" class="flex items-center gap-1">
                <button
                    type="button"
                    class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted hover:bg-surface hover:text-ink disabled:pointer-events-none disabled:opacity-40"
                    :disabled="records.meta.current_page <= 1"
                    :aria-label="t('previous')"
                    :title="t('previous')"
                    @click="goToPage(records!.meta.current_page - 1)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                </button>
                <template v-for="(page, index) in pages" :key="page ?? `gap-${index}`">
                    <span v-if="page === null" class="inline-flex size-8 items-center justify-center" aria-hidden="true">…</span>
                    <button
                        v-else
                        type="button"
                        class="inline-flex h-8 min-w-8 cursor-pointer items-center justify-center rounded-md px-1.5 tabular-nums"
                        :class="page === records.meta.current_page ? 'bg-accent font-medium text-accent-ink' : 'text-ink hover:bg-surface'"
                        :aria-current="page === records.meta.current_page ? 'page' : undefined"
                        :aria-label="t('go_to_page', { page })"
                        @click="goToPage(page)"
                    >
                        {{ page }}
                    </button>
                </template>
                <button
                    type="button"
                    class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted hover:bg-surface hover:text-ink disabled:pointer-events-none disabled:opacity-40"
                    :disabled="records.meta.current_page >= records.meta.last_page"
                    :aria-label="t('next')"
                    :title="t('next')"
                    @click="goToPage(records!.meta.current_page + 1)"
                >
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </div>
        </nav>

        <div
            v-if="selectsRows && selectedIds.length > 0"
            role="region"
            :aria-label="t('bulk_actions', { name: resource.label.toLowerCase() })"
            class="sticky bottom-4 z-20 mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-line bg-surface px-3 py-2 text-sm shadow-overlay"
            data-bulk-bar
        >
            <span class="rounded bg-accent-soft px-2 py-0.5 text-xs font-medium text-accent tabular-nums" role="status">{{ t('selected_count', { count: selectedIds.length }) }}</span>
            <AppActions v-if="allowedBulkActions.length > 0" :actions="allowedBulkActions" :uri-key="uriKey" :record-ids="selectedIds" @done="onBulkActionDone" />
            <span v-else class="text-muted">{{ t('bulk_none_allowed') }}</span>
            <button type="button" class="ml-auto inline-flex cursor-pointer items-center gap-1 rounded-md px-2 py-1 text-muted hover:bg-raised hover:text-ink" @click="selectedIds = []">
                <X class="size-4" aria-hidden="true" />
                {{ t('clear_selection') }}
            </button>
        </div>

        <InlineEditPopover
            v-if="editingCell"
            :key="cellKey(editingCell.record, editingCell.column)"
            :resource="resource"
            :record="editingCell.record"
            :column="editingCell.column"
            :anchor="editingCell.anchor"
            @saved="onInlineSaved"
            @close="closeInlineEditor"
        />

        <ConfirmDialog
            :open="recordToDelete !== null"
            :title="t('delete_heading', { name: resource.singular_label.toLowerCase() })"
            :confirm-label="t('delete')"
            :busy="isDeleting"
            @cancel="recordToDelete = null"
            @confirm="deleteRecord"
        >
            {{ t(resource.soft_deletes ? 'delete_body_restorable' : 'delete_body', { title: recordToDelete?.title ?? '' }) }}
        </ConfirmDialog>

        <ConfirmDialog
            :open="isConfirmingEmptyBin"
            :title="t('recycle_bin_clear_heading')"
            :confirm-label="t('recycle_bin_clear')"
            :busy="isDeleting"
            @cancel="isConfirmingEmptyBin = false"
            @confirm="emptyRecycleBin"
        >
            {{ t('recycle_bin_clear_body', { name: resource.singular_label.toLowerCase() }) }}
        </ConfirmDialog>

        <ConfirmDialog
            :open="recordToForceDelete !== null"
            :title="t('force_delete_heading', { name: resource.singular_label.toLowerCase() })"
            :confirm-label="t('force_delete')"
            :busy="isDeleting"
            @cancel="recordToForceDelete = null"
            @confirm="forceDeleteRecord"
        >
            {{ t('force_delete_body', { title: recordToForceDelete?.title ?? '' }) }}
        </ConfirmDialog>

        <ConfirmDialog
            v-if="resource.duplicate?.confirm"
            :open="recordToDuplicate !== null"
            :title="duplicating.confirmHeading(recordToDuplicate)"
            :confirm-label="t('duplicate')"
            tone="neutral"
            :busy="isDuplicating"
            @cancel="duplicating.cancel()"
            @confirm="duplicating.confirm()"
        >
            {{ resource.duplicate.confirm }}
        </ConfirmDialog>
    </div>
</template>
