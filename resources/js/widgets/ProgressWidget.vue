<!-- The progress card: a value against a target, as a bar with the share reached, and a range choice. -->
<script setup lang="ts">
import { computed } from 'vue';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';

interface ProgressMeta {
    ranges: { value: string; label: string }[];
    default_range: string;
    format: 'number' | 'currency' | 'percent';
    currency: string | null;
    decimals: number | null;
    prefix: string | null;
    suffix: string | null;
    color: string | null;
}

interface Widget {
    key: string;
    label: string;
    help: string | null;
    icon: string | null;
    meta: Record<string, unknown>;
}

interface ProgressData {
    value: number | null;
    target: number | null;
    percent: number | null;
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

/** Bar colours per palette colour, matching Select::BADGE_COLORS. */
const barClasses: Record<string, string> = {
    gray: 'bg-muted',
    blue: 'bg-accent',
    green: 'bg-success',
    red: 'bg-danger',
    amber: 'bg-warning',
    purple: 'bg-violet',
};

const locale = document.documentElement.lang || undefined;
const meta = computed(() => props.widget.meta as unknown as ProgressMeta);
const progress = computed(() => props.data as ProgressData | null);
const range = computed(() => props.params.range ?? progress.value?.range ?? meta.value.default_range);
const percent = computed(() => progress.value?.percent ?? null);
const isMet = computed(() => (percent.value ?? 0) >= 100);
const barColor = computed(() => barClasses[meta.value.color ?? (isMet.value ? 'green' : 'blue')] ?? 'bg-accent');

const valueText = computed(() => (progress.value?.value === null || progress.value?.value === undefined ? t('metric_no_data') : formatNumber(progress.value.value, meta.value)));
const targetText = computed(() => (progress.value?.target === null || progress.value?.target === undefined ? null : formatNumber(progress.value.target, meta.value)));
const percentText = computed(() => (percent.value === null ? null : new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(percent.value)));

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

        <div v-else-if="!progress" class="flex flex-col gap-3" aria-hidden="true">
            <span class="h-7 w-32 animate-pulse rounded bg-line motion-reduce:animate-none" />
            <span class="h-2 animate-pulse rounded-full bg-line motion-reduce:animate-none" />
        </div>

        <div v-else class="flex flex-col gap-2.5" :class="{ 'opacity-60 transition-opacity': loading }">
            <p class="flex flex-wrap items-baseline gap-x-2">
                <span class="text-2xl font-semibold tracking-tight text-ink tabular-nums">{{ valueText }}</span>
                <span v-if="targetText" class="text-sm text-muted tabular-nums">{{ t('progress_of_target', { target: targetText }) }}</span>
            </p>
            <div
                class="h-2 overflow-hidden rounded-full bg-raised ring-1 ring-line ring-inset"
                role="progressbar"
                :aria-label="widget.label"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuenow="percent === null ? undefined : Math.min(percent, 100)"
                :aria-valuetext="percentText === null ? undefined : t('progress_percent', { percent: percentText })"
            >
                <div class="h-full rounded-full transition-[width] motion-reduce:transition-none" :class="barColor" :style="{ width: `${Math.min(percent ?? 0, 100)}%` }" />
            </div>
            <p v-if="percentText" class="text-xs text-muted" aria-hidden="true">{{ t('progress_percent', { percent: percentText }) }}</p>
        </div>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
