<!-- The breakdown chart: one number split into groups as a donut or bars, with a legend of values and shares, and a range choice. -->
<script setup lang="ts">
import { computed } from 'vue';
import AppChart from '@/components/AppChart.vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';

interface BreakdownMeta {
    ranges: { value: string; label: string }[];
    default_range: string;
    chart: 'donut' | 'bar';
    shows_total: boolean;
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

interface Segment {
    key: string | number | null;
    label: string;
    value: number | null;
    color: string | null;
}

interface BreakdownData {
    segments: Segment[];
    total: number | null;
    range: string;
}

const props = defineProps<{
    widget: Widget;
    data: Record<string, unknown> | null;
    loading: boolean;
    error: string | null;
    params: Record<string, string>;
}>();

const emit = defineEmits<{ 'update:params': [params: Record<string, string>]; retry: [] }>();

/** Colours segments without one take, in turn. The chart uses the same names, so the legend matches it. */
const cycle = ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'chart-5', 'chart-6', 'chart-7', 'chart-8'];

/** Legend dots per palette colour, matching Select::BADGE_COLORS. */
const dotClasses: Record<string, string> = {
    blue: 'bg-accent',
    green: 'bg-success',
    amber: 'bg-warning',
    purple: 'bg-violet',
    red: 'bg-danger',
    gray: 'bg-muted',
    'chart-1': 'bg-chart-1',
    'chart-2': 'bg-chart-2',
    'chart-3': 'bg-chart-3',
    'chart-4': 'bg-chart-4',
    'chart-5': 'bg-chart-5',
    'chart-6': 'bg-chart-6',
    'chart-7': 'bg-chart-7',
    'chart-8': 'bg-chart-8',
};

const locale = document.documentElement.lang || undefined;
const meta = computed(() => props.widget.meta as unknown as BreakdownMeta);
const breakdown = computed(() => props.data as BreakdownData | null);
const range = computed(() => props.params.range ?? breakdown.value?.range ?? meta.value.default_range);

const segments = computed(() => {
    const total = breakdown.value?.total ?? null;
    const percent = new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 1 });
    let nextColor = 0;

    return (breakdown.value?.segments ?? []).map((segment) => ({
        ...segment,
        color: segment.color ?? cycle[nextColor++ % cycle.length],
        text: segment.value === null ? '–' : formatNumber(segment.value, meta.value),
        share: total && segment.value !== null ? percent.format(segment.value / total) : null,
    }));
});

const total = computed(() => (breakdown.value?.total === null || breakdown.value?.total === undefined ? null : formatNumber(breakdown.value.total, meta.value)));
const isEmpty = computed(() => segments.value.every((segment) => !segment.value));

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

        <div v-else-if="!breakdown" class="flex items-center gap-4" aria-hidden="true">
            <span class="size-40 flex-none animate-pulse rounded-full bg-raised motion-reduce:animate-none" />
            <span class="flex flex-1 flex-col gap-2">
                <span v-for="index in 3" :key="index" class="h-4 animate-pulse rounded bg-line motion-reduce:animate-none" />
            </span>
        </div>

        <p v-else-if="isEmpty" class="flex h-40 items-center justify-center rounded-md bg-raised text-sm text-muted">{{ t('chart_empty') }}</p>

        <div
            v-else
            class="flex flex-col gap-4"
            :class="{ 'opacity-60 transition-opacity': loading, 'items-center @sm:flex-row @sm:justify-center @sm:gap-6': meta.chart === 'donut' }"
        >
            <div v-if="meta.chart === 'donut'" class="relative size-44 flex-none">
                <AppChart
                    type="donut"
                    :labels="segments.map((segment) => segment.label)"
                    :values="segments.map((segment) => segment.value)"
                    :colors="segments.map((segment) => segment.color)"
                    :label="widget.label"
                    :number-format="meta"
                    height-class="size-44"
                />
                <p v-if="total !== null" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center" aria-hidden="true">
                    <span class="max-w-28 truncate text-lg font-semibold text-ink tabular-nums">{{ total }}</span>
                    <span class="text-xs text-muted">{{ t('trend_total') }}</span>
                </p>
            </div>
            <AppChart
                v-else
                type="horizontal-bar"
                :labels="segments.map((segment) => segment.label)"
                :values="segments.map((segment) => segment.value)"
                :colors="segments.map((segment) => segment.color)"
                :label="widget.label"
                :number-format="meta"
                :height-class="segments.length > 6 ? 'h-72' : 'h-48'"
            />

            <!-- As wide as its content, so each value and share stay next to their label. -->
            <ul
                v-if="meta.chart === 'donut'"
                class="grid max-w-full min-w-0 grid-cols-[auto_minmax(0,auto)_auto_auto] items-center gap-x-2.5 gap-y-1.5 text-sm"
                aria-hidden="true"
            >
                <li v-for="segment in segments" :key="String(segment.key)" class="contents">
                    <span class="size-2.5 rounded-full" :class="dotClasses[segment.color] ?? 'bg-accent'" />
                    <span class="max-w-40 truncate text-ink">{{ segment.label }}</span>
                    <span class="text-right font-medium text-ink tabular-nums">{{ segment.text }}</span>
                    <span class="text-right text-xs text-muted tabular-nums">{{ segment.share ?? '' }}</span>
                </li>
            </ul>
        </div>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
