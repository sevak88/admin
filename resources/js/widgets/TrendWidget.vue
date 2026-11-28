<!-- The trend chart: one number over time as a line, area or bars, with its total, the change on the previous period and a range choice. -->
<script setup lang="ts">
import { computed } from 'vue';
import AppChart from '@/components/AppChart.vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';

interface TrendMeta {
    ranges: { value: string; label: string }[];
    default_range: string;
    chart: 'line' | 'area' | 'bar';
    color: string | null;
    shows_total: boolean;
    lower_is_better: boolean;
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

interface TrendData {
    labels: string[];
    values: (number | null)[];
    unit: 'hour' | 'day' | 'week' | 'month';
    total: number | null;
    previous_total: number | null;
    change: number | null;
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

const locale = document.documentElement.lang || undefined;
const meta = computed(() => props.widget.meta as unknown as TrendMeta);
const trend = computed(() => props.data as TrendData | null);
const range = computed(() => props.params.range ?? trend.value?.range ?? meta.value.default_range);

/** Step keys are local dates such as 2026-11-07 or 2026-11-07 14:00:00, so build dates from their parts. */
function stepDate(key: string): Date {
    const [year, month, day, hour] = key.split(/[- :]/).map(Number);

    return new Date(year, month - 1, day, hour || 0);
}

const labels = computed(() => {
    const unit = trend.value?.unit ?? 'day';
    const options: Intl.DateTimeFormatOptions =
        unit === 'hour' ? { hour: 'numeric' } : unit === 'month' ? { month: 'short', year: 'numeric' } : { month: 'short', day: 'numeric' };
    const formatter = new Intl.DateTimeFormat(locale, options);

    return (trend.value?.labels ?? []).map((key) => formatter.format(stepDate(key)));
});

const total = computed(() => (trend.value?.total === null || trend.value?.total === undefined ? null : formatNumber(trend.value.total, meta.value)));

const change = computed(() => {
    const value = trend.value?.change;

    if (value === null || value === undefined) {
        return null;
    }

    const isGood = value === 0 ? null : (value > 0) !== meta.value.lower_is_better;
    const amount = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(Math.abs(value));

    return {
        icon: value > 0 ? 'trending-up' : value < 0 ? 'trending-down' : 'minus',
        text: `${amount}%`,
        sentence: value > 0 ? t('metric_up', { change: amount }) : value < 0 ? t('metric_down', { change: amount }) : t('metric_unchanged'),
        classes: isGood === null ? 'bg-raised text-muted' : isGood ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger',
    };
});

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

        <div v-else-if="!trend" class="flex flex-col gap-3" aria-hidden="true">
            <span v-if="meta.shows_total" class="h-7 w-28 animate-pulse rounded bg-line motion-reduce:animate-none" />
            <span class="h-56 animate-pulse rounded-md bg-raised motion-reduce:animate-none" />
        </div>

        <template v-else>
            <div v-if="total !== null" class="flex flex-wrap items-baseline gap-x-3 gap-y-1" :class="{ 'opacity-60 transition-opacity': loading }">
                <p class="text-2xl font-semibold tracking-tight text-ink tabular-nums">
                    <span class="sr-only">{{ t('trend_total') }}: </span>{{ total }}
                </p>
                <p v-if="change" class="flex items-center gap-1.5 text-xs">
                    <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 font-medium" :class="change.classes" aria-hidden="true">
                        <component :is="icon(change.icon)" class="size-3.5" />
                        {{ change.text }}
                    </span>
                    <span class="text-muted" aria-hidden="true">{{ t('metric_compared') }}</span>
                    <span class="sr-only">{{ change.sentence }}</span>
                </p>
            </div>

            <p v-if="!trend.labels.length" class="flex h-56 items-center justify-center rounded-md bg-raised text-sm text-muted">{{ t('chart_empty') }}</p>
            <AppChart
                v-else
                :class="{ 'opacity-60 transition-opacity': loading }"
                :type="meta.chart"
                :labels="labels"
                :values="trend.values"
                :colors="[meta.color]"
                :label="widget.label"
                :number-format="meta"
            />
        </template>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
