<script setup lang="ts">
import { Trash2 } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldDefinition, FieldOption, FieldProps } from '@/types';

/**
 * Chosen records as rows with the pivot fields in `meta.pivot_fields`, and a dropdown that adds a row.
 *
 * It cannot be published with admin:publish, because it uses the field registry and the icon library.
 */
interface PivotRow {
    id: string | number;
    pivot: Record<string, unknown>;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: PivotRow[]] }>();
const route = useRoute();

/** Lists have no room for every related record, so they show this many and a count of the rest. */
const INDEX_LIMIT = 3;

const pivotFields = computed(() => (props.field.meta.pivot_fields as FieldDefinition[] | undefined) ?? []);
const formPivotFields = computed(() => pivotFields.value.filter((field) => field.meta.hidden_input !== true));
const readPivotFields = computed(() => pivotFields.value.filter((field) => field.visibility[props.mode === 'index' ? 'index' : 'detail']));
const relatedLabel = computed(() => String(props.field.meta.related_label ?? ''));
const baseId = computed(() => props.inputId ?? `pivot-${props.field.attribute}`);
const formContext = computed(() => ((props.recordId !== undefined ? props.recordId !== null : Boolean(route.params.id)) ? 'update' : 'create'));

const isRow = (value: unknown): value is PivotRow => value !== null && typeof value === 'object' && 'id' in value;

/** A working copy, because props only change when the form re-renders, so two changes in one tick would lose the first. */
const rows = ref<PivotRow[]>([]);

watch(
    () => props.modelValue,
    (value) => {
        rows.value = Array.isArray(value) ? value.filter(isRow) : [];
    },
    { immediate: true },
);

/** Titles of chosen records, from `labels` and from options picked since. */
const knownTitles = ref<Record<string, string>>({});

watch(
    () => props.displayValue,
    (titles) => {
        if (typeof titles === 'object' && titles !== null) {
            knownTitles.value = { ...knownTitles.value, ...titles };
        }
    },
    { immediate: true },
);

const titleFor = (key: string | number): string => knownTitles.value[String(key)] ?? String(key);
const shownRows = computed(() => (props.mode === 'index' ? rows.value.slice(0, INDEX_LIMIT) : rows.value));
const hiddenCount = computed(() => rows.value.length - shownRows.value.length);
const announcement = ref('');

const options = ref<FieldOption[]>([]);
const isLoading = ref(false);
const hasMore = ref(false);
const loadError = ref<string | null>(null);
/** Changing the key empties the dropdown after a choice. */
const selectKey = ref(0);

let searchTimer: number | undefined;
let currentSearch = '';
let currentPage = 1;
let latestRequest = 0;

const addOptions = computed(() =>
    options.value.filter((option) => !rows.value.some((row) => String(row.id) === String(option.id))).map((option) => ({ value: option.id, label: option.title })),
);

/** The form's values of the fields this one depends on, so the server's dependsOn() callbacks can narrow the options. */
const dependsParams = computed((): Record<string, string> => {
    const attributes = props.field.depends_on ?? [];
    const params: Record<string, string> = {};

    if (attributes.length > 0) {
        params.depends = JSON.stringify(Object.fromEntries(attributes.map((attribute) => [attribute, props.formValues?.[attribute] ?? null])));
    }

    return params;
});

/** Only the latest request applies, so a slow response cannot replace a newer search. */
async function loadPage(searchTerm: string, page: number): Promise<void> {
    const requestNumber = ++latestRequest;

    isLoading.value = true;

    try {
        const result = await api.fieldOptionPage(String(route.params.resource), props.field.attribute, searchTerm, page, dependsParams.value);

        if (requestNumber !== latestRequest) {
            return;
        }

        const knownIds = new Set(page === 1 ? [] : options.value.map((option) => option.id));

        options.value = page === 1 ? result.options : [...options.value, ...result.options.filter((option) => !knownIds.has(option.id))];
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

watch(dependsParams, (current, previous) => {
    if (props.mode === 'form' && !props.field.readonly && JSON.stringify(current) !== JSON.stringify(previous)) {
        void loadPage('', 1);
    }
});

/** When every loaded option is already chosen, load more, so the dropdown never looks empty while records are left. */
watch([addOptions, hasMore, isLoading], () => {
    if (props.mode === 'form' && addOptions.value.length === 0 && hasMore.value && !isLoading.value) {
        void loadPage(currentSearch, currentPage + 1);
    }
});

function setRows(nextRows: PivotRow[]): void {
    rows.value = nextRows;
    emit('update:modelValue', nextRows);
}

const inputKey = (index: number, field: FieldDefinition): string => `${baseId.value}.${index}.pivot.${field.attribute}`;

function cellErrors(index: number, field: FieldDefinition): string[] | undefined {
    const key = `${index}.pivot.${field.attribute}`;
    const messages = Object.entries(props.errors ?? {})
        .filter(([errorKey]) => errorKey === key || errorKey.startsWith(`${key}.`))
        .flatMap(([, errorMessages]) => errorMessages);

    return messages.length > 0 ? messages : undefined;
}

const rowError = (index: number): string | undefined => (props.errors?.[String(index)] ?? props.errors?.[`${index}.id`] ?? props.errors?.[`${index}.pivot`])?.[0];

function blankPivot(): Record<string, unknown> {
    return Object.fromEntries(pivotFields.value.map((field) => [field.attribute, Array.isArray(field.default) ? [...field.default] : (field.default ?? null)]));
}

async function add(value: string | number | null | (string | number)[]): Promise<void> {
    if (value === null || Array.isArray(value)) {
        return;
    }

    const option = options.value.find((candidate) => String(candidate.id) === String(value));

    if (option) {
        knownTitles.value = { ...knownTitles.value, [String(option.id)]: option.title };
    }

    const index = rows.value.length;

    setRows([...rows.value, { id: value, pivot: blankPivot() }]);
    announcement.value = t('pivot_added', { title: titleFor(value) });
    selectKey.value++;

    await nextTick();

    const firstField = formPivotFields.value[0];

    if (firstField) {
        document.getElementById(inputKey(index, firstField))?.focus();
    }
}

async function remove(index: number): Promise<void> {
    announcement.value = t('pivot_removed', { title: titleFor(rows.value[index].id) });
    setRows(rows.value.filter((_, rowIndex) => rowIndex !== index));

    await nextTick();

    document.getElementById(baseId.value)?.focus();
}

function updatePivot(index: number, attribute: string, value: unknown): void {
    setRows(rows.value.map((row, rowIndex) => (rowIndex === index ? { ...row, pivot: { ...row.pivot, [attribute]: value } } : row)));
}

onMounted(() => {
    if (props.mode === 'form' && !props.field.readonly) {
        void loadPage('', 1);
    }
});

onBeforeUnmount(() => window.clearTimeout(searchTimer));
</script>

<template>
    <div v-if="mode === 'form'" class="flex flex-col gap-2">
        <p v-if="rows.length === 0" class="rounded-md border border-dashed border-line px-4 py-3 text-sm text-muted">{{ t('pivot_empty') }}</p>

        <div
            v-for="(row, index) in rows"
            :key="String(row.id)"
            role="group"
            :aria-labelledby="`${baseId}.${index}.title`"
            class="rounded-md border border-line bg-surface"
            :class="{ 'border-danger': rowError(index) }"
            :data-pivot-row="row.id"
        >
            <div class="flex items-center gap-2 rounded-t-md border-b border-line bg-raised py-1.5 pr-2 pl-3">
                <h3 :id="`${baseId}.${index}.title`" class="min-w-0 flex-1 truncate text-sm font-medium">{{ titleFor(row.id) }}</h3>
                <button
                    v-if="!field.readonly"
                    type="button"
                    class="inline-flex rounded-md p-1.5 text-muted hover:bg-raised hover:text-danger"
                    :aria-label="t('repeater_remove', { item: titleFor(row.id) })"
                    :title="t('repeater_remove', { item: titleFor(row.id) })"
                    data-pivot-remove
                    @click="remove(index)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
            </div>
            <div class="grid gap-3 p-3" :class="{ 'sm:grid-cols-2': formPivotFields.length > 1 }">
                <p v-if="rowError(index)" role="alert" class="text-sm text-danger sm:col-span-full">{{ rowError(index) }}</p>
                <div v-for="pivotField in formPivotFields" :key="pivotField.attribute" class="min-w-0">
                    <label :for="inputKey(index, pivotField)" class="text-sm font-medium">
                        {{ pivotField.label }}
                        <template v-if="pivotField.required?.[formContext]">
                            <span class="text-danger" aria-hidden="true">*</span>
                            <span class="sr-only">{{ t('required') }}</span>
                        </template>
                    </label>
                    <div class="mt-1.5">
                        <component
                            :is="resolveField(pivotField.component)"
                            :field="field.readonly ? { ...pivotField, readonly: true } : pivotField"
                            mode="form"
                            :model-value="row.pivot?.[pivotField.attribute]"
                            :form-values="row.pivot"
                            :locale="locale"
                            :record-id="recordId"
                            :input-id="inputKey(index, pivotField)"
                            :described-by="cellErrors(index, pivotField) ? `error-${inputKey(index, pivotField)}` : pivotField.help ? `help-${inputKey(index, pivotField)}` : undefined"
                            :invalid="Boolean(cellErrors(index, pivotField))"
                            @update:model-value="updatePivot(index, pivotField.attribute, $event)"
                        />
                    </div>
                    <p v-if="cellErrors(index, pivotField)" :id="`error-${inputKey(index, pivotField)}`" class="mt-1 text-sm text-danger">{{ cellErrors(index, pivotField)?.[0] }}</p>
                    <p v-else-if="pivotField.help" :id="`help-${inputKey(index, pivotField)}`" class="mt-1 text-sm text-muted">{{ pivotField.help }}</p>
                </div>
            </div>
        </div>

        <AppSelect
            :key="selectKey"
            :model-value="null"
            :options="addOptions"
            :placeholder="t('attach_existing', { name: relatedLabel })"
            :input-id="baseId"
            :described-by="describedBy"
            :disabled="field.readonly"
            :invalid="invalid"
            :loading="isLoading"
            :has-more="hasMore"
            :clearable="false"
            remote
            data-pivot-add
            @update:model-value="add"
            @search="onSearch"
            @load-more="loadPage(currentSearch, currentPage + 1)"
        />
        <p v-if="loadError" class="text-sm text-danger">{{ loadError }}</p>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
    </div>

    <span v-else-if="rows.length === 0" class="text-muted">{{ t('empty') }}</span>

    <span v-else-if="mode === 'index'" class="inline-flex flex-wrap items-center gap-1">
        <span v-for="row in shownRows" :key="String(row.id)" class="inline-flex items-center gap-1.5 rounded bg-accent-soft px-2 py-0.5 text-xs text-accent">
            <span class="font-medium">{{ titleFor(row.id) }}</span>
            <template v-for="pivotField in readPivotFields" :key="pivotField.attribute">
                <span v-if="row.pivot?.[pivotField.attribute] !== null && row.pivot?.[pivotField.attribute] !== undefined" :title="pivotField.label">
                    <component :is="resolveField(pivotField.component)" :field="pivotField" mode="index" :model-value="row.pivot[pivotField.attribute]" />
                </span>
            </template>
        </span>
        <span v-if="hiddenCount > 0" class="text-xs text-muted">{{ t('and_more', { count: hiddenCount }) }}</span>
    </span>

    <div v-else class="overflow-x-auto rounded-md border border-line">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-raised text-xs text-muted">
                <tr>
                    <th scope="col" class="px-3 py-2 font-medium"><span class="sr-only">{{ field.label }}</span></th>
                    <th v-for="pivotField in readPivotFields" :key="pivotField.attribute" scope="col" class="px-3 py-2 font-medium whitespace-nowrap">{{ pivotField.label }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line-soft">
                <tr v-for="row in rows" :key="String(row.id)">
                    <th scope="row" class="px-3 py-2 font-medium">{{ titleFor(row.id) }}</th>
                    <td v-for="pivotField in readPivotFields" :key="pivotField.attribute" class="px-3 py-2">
                        <component :is="resolveField(pivotField.component)" :field="pivotField" mode="detail" :model-value="row.pivot?.[pivotField.attribute]" />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
