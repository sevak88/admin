<script setup lang="ts">
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';
import AppButton from '@/components/AppButton.vue';
import { inputClasses } from '@/fields/styles';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * Rows of a key and a value, with errors shown under their row.
 *
 * It cannot be published with admin:publish, because it reads `errors` and uses the icon library.
 */
interface Row {
    key: string;
    value: string | null;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: Row[]] }>();

/** A working copy, because props only change when the form re-renders, so two changes in one tick would lose the first. */
const rows = ref<Row[]>([]);
/** Keys only live in the browser, so removing a row keeps the inputs of the others. */
const rowIds = ref<number[]>([]);
let nextRowId = 0;

watch(
    () => props.modelValue,
    (value) => {
        rows.value = Array.isArray(value) ? (value as Row[]) : [];

        if (rowIds.value.length !== rows.value.length) {
            rowIds.value = rows.value.map(() => nextRowId++);
        }
    },
    { immediate: true },
);

const keyLabel = computed(() => String(props.field.meta.key_label ?? ''));
const valueLabel = computed(() => String(props.field.meta.value_label ?? ''));
const maxRows = computed(() => (props.field.meta.max_rows as number | null | undefined) ?? null);
const hasRoom = computed(() => maxRows.value === null || rows.value.length < maxRows.value);
const baseId = computed(() => props.inputId ?? `key-value-${props.field.attribute}`);
const summary = computed(() => rows.value.map((row) => `${row.key}: ${row.value ?? ''}`).join(', '));

const cellId = (index: number, part: 'key' | 'value'): string => `${baseId.value}.${index}.${part}`;
const cellErrors = (index: number, part: 'key' | 'value'): string[] | undefined => props.errors?.[`${index}.${part}`];

function rowError(index: number): string | undefined {
    return (props.errors?.[String(index)] ?? cellErrors(index, 'key') ?? cellErrors(index, 'value'))?.[0];
}

function setRows(nextRows: Row[]): void {
    rows.value = nextRows;
    emit('update:modelValue', nextRows);
}

function updateRow(index: number, part: 'key' | 'value', event: Event): void {
    const { value } = event.target as HTMLInputElement;

    setRows(rows.value.map((row, rowIndex) => (rowIndex === index ? { ...row, [part]: value } : row)));
}

async function addRow(): Promise<void> {
    rowIds.value = [...rowIds.value, nextRowId++];
    setRows([...rows.value, { key: '', value: '' }]);

    await nextTick();

    document.getElementById(cellId(rows.value.length - 1, 'key'))?.focus();
}

async function removeRow(index: number): Promise<void> {
    rowIds.value = rowIds.value.filter((_, rowIndex) => rowIndex !== index);
    setRows(rows.value.filter((_, rowIndex) => rowIndex !== index));

    await nextTick();

    const nextFocus = Math.min(index, rows.value.length - 1);

    document.getElementById(nextFocus >= 0 ? cellId(nextFocus, 'key') : `${baseId.value}.add`)?.focus();
}

const rowClasses = 'grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)_2rem] items-center gap-2';
</script>

<template>
    <span v-if="mode !== 'form' && rows.length === 0" class="text-muted">{{ t('empty') }}</span>
    <span v-else-if="mode === 'index'" class="line-clamp-2 max-w-xs" :title="summary">{{ summary }}</span>
    <dl v-else-if="mode === 'detail'" class="divide-y divide-line-soft rounded-md border border-line">
        <div v-for="row in rows" :key="row.key" class="grid gap-0.5 px-3 py-2 sm:grid-cols-[9rem_1fr] sm:gap-3">
            <dt class="break-words text-muted">{{ row.key }}</dt>
            <dd class="min-w-0 break-words">{{ row.value || t('empty') }}</dd>
        </div>
    </dl>

    <div
        v-else
        :id="baseId"
        role="group"
        :aria-label="field.label"
        :aria-describedby="describedBy"
        tabindex="-1"
        class="flex flex-col gap-2 rounded-md focus-visible:outline-2 focus-visible:outline-accent"
        :class="{ 'outline outline-danger': invalid && rows.length === 0 }"
    >
        <p v-if="rows.length === 0" class="rounded-md border border-dashed border-line px-4 py-3 text-sm text-muted">{{ t('key_value_empty') }}</p>
        <div v-else :class="rowClasses" class="text-xs font-medium text-muted" aria-hidden="true">
            <span>{{ keyLabel }}</span>
            <span>{{ valueLabel }}</span>
        </div>

        <div v-for="(row, index) in rows" :key="rowIds[index]" :data-key-value-row="index">
            <div :class="rowClasses">
                <input
                    v-for="part in ['key', 'value'] as const"
                    :id="cellId(index, part)"
                    :key="part"
                    type="text"
                    autocomplete="off"
                    :value="row[part] ?? ''"
                    :disabled="field.readonly"
                    :aria-label="t('key_value_input', { column: part === 'key' ? keyLabel : valueLabel, number: index + 1 })"
                    :aria-invalid="Boolean(cellErrors(index, part)) || undefined"
                    :aria-describedby="rowError(index) ? `${baseId}.${index}.error` : undefined"
                    :class="inputClasses"
                    @input="updateRow(index, part, $event)"
                />
                <button
                    v-if="!field.readonly"
                    type="button"
                    class="inline-flex justify-center rounded-md p-1.5 text-muted hover:bg-raised hover:text-danger"
                    :aria-label="t('key_value_remove', { number: index + 1 })"
                    :title="t('key_value_remove', { number: index + 1 })"
                    data-key-value-remove
                    @click="removeRow(index)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
            </div>
            <p v-if="rowError(index)" :id="`${baseId}.${index}.error`" class="mt-1 text-sm text-danger">{{ rowError(index) }}</p>
        </div>

        <div v-if="!field.readonly">
            <AppButton v-if="hasRoom" :id="`${baseId}.add`" data-key-value-add @click="addRow">
                <Plus class="size-4" aria-hidden="true" />
                {{ t('key_value_add') }}
            </AppButton>
            <p v-else class="text-sm text-muted">{{ t('key_value_max', { count: maxRows ?? 0 }) }}</p>
        </div>
    </div>
</template>
