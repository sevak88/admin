<!-- The table: rows the host returns in declared columns, with numbers aligned and formatted, and a range choice. -->
<script setup lang="ts">
import { computed } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';

interface TableMeta {
    ranges: { value: string; label: string }[];
    default_range: string;
    columns: { key: string; label: string; numeric: boolean }[];
    format: 'number' | 'currency' | 'percent';
    currency: string | null;
    decimals: number | null;
    prefix: string | null;
    suffix: string | null;
}

interface Widget {
    key: string;
    label: string;
    help: string | null;
    icon: string | null;
    meta: Record<string, unknown>;
}

type Cell = string | number | boolean | null;

const props = defineProps<{
    widget: Widget;
    data: Record<string, unknown> | null;
    loading: boolean;
    error: string | null;
    params: Record<string, string>;
}>();

const emit = defineEmits<{ 'update:params': [params: Record<string, string>]; retry: [] }>();

const meta = computed(() => props.widget.meta as unknown as TableMeta);
const rows = computed(() => (props.data?.rows ?? null) as Record<string, Cell>[] | null);
const range = computed(() => props.params.range ?? (props.data?.range as string | undefined) ?? meta.value.default_range);

function cellText(value: Cell, numeric: boolean): string {
    if (value === null || value === '') {
        return '–';
    }

    if (numeric && typeof value === 'number') {
        return formatNumber(value, meta.value);
    }

    return String(value);
}

function chooseRange(value: unknown): void {
    if (typeof value === 'string' && value !== range.value) {
        emit('update:params', { ...props.params, range: value });
    }
}
</script>

<template>
    <article class="@container flex h-full flex-col gap-3 rounded-lg bg-surface shadow-card p-4" :aria-busy="loading">
        <!-- A narrow card puts the range under its label, so the label is never cut short. -->
        <header class="flex flex-col items-start gap-2 @xs:flex-row @xs:justify-between">
            <div class="flex min-w-0 items-center gap-2">
                <component :is="icon(widget.icon)" v-if="widget.icon" class="size-4 flex-none text-muted" aria-hidden="true" />
                <h2 class="truncate text-sm font-medium text-muted">{{ widget.label }}</h2>
            </div>
            <div v-if="meta.ranges.length > 1" class="w-36 flex-none">
                <AppSelect
                    :model-value="range"
                    :options="meta.ranges"
                    :clearable="false"
                    :aria-label="t('widget_range', { name: widget.label })"
                    @update:model-value="chooseRange"
                />
            </div>
        </header>

        <div v-if="error" role="alert" class="flex flex-wrap items-center gap-2 text-sm text-danger">
            <span>{{ t('widget_failed') }}</span>
            <button type="button" class="font-medium underline underline-offset-2 hover:no-underline" @click="emit('retry')">{{ t('widget_retry') }}</button>
        </div>

        <div v-else-if="!rows" class="flex flex-col gap-2.5" aria-hidden="true">
            <span v-for="index in 4" :key="index" class="h-5 animate-pulse rounded bg-line motion-reduce:animate-none" />
        </div>

        <p v-else-if="!rows.length" class="rounded-md bg-raised px-3 py-6 text-center text-sm text-muted">{{ t('table_empty') }}</p>

        <div v-else class="relative -mx-4 max-h-96 overflow-auto" :class="{ 'opacity-60 transition-opacity': loading }">
            <table class="w-full text-sm">
                <thead class="sticky top-0 bg-surface">
                    <tr class="border-b border-line text-[0.6875rem] font-semibold tracking-wider text-muted uppercase">
                        <th
                            v-for="column in meta.columns"
                            :key="column.key"
                            scope="col"
                            class="px-4 py-2 font-medium"
                            :class="column.numeric ? 'text-right' : 'text-left'"
                        >
                            {{ column.label }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="(row, index) in rows" :key="index">
                        <td
                            v-for="column in meta.columns"
                            :key="column.key"
                            class="max-w-56 truncate px-4 py-2 text-ink"
                            :class="{ 'text-right tabular-nums': column.numeric }"
                        >
                            {{ cellText(row[column.key] ?? null, column.numeric) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
