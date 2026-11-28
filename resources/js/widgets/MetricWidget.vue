<!-- The metric card: one number, its change on the previous period, and a range choice. -->
<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AppSelect from '@/components/AppSelect.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';

interface MetricMeta {
    ranges: { value: string; label: string }[];
    default_range: string;
    compared: boolean;
    lower_is_better: boolean;
    format: 'number' | 'currency' | 'percent';
    currency: string | null;
    decimals: number | null;
    prefix: string | null;
    suffix: string | null;
    color: string | null;
    link: { type: 'resource'; resource: string } | { type: 'url'; url: string } | null;
}

interface Widget {
    key: string;
    label: string;
    help: string | null;
    icon: string | null;
    meta: Record<string, unknown>;
}

interface MetricData {
    value: number | null;
    previous: number | null;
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

/** Icon backgrounds per palette colour, matching Select::BADGE_COLORS. */
const colorClasses: Record<string, string> = {
    gray: 'bg-raised text-muted',
    blue: 'bg-accent-soft text-accent',
    green: 'bg-success-soft text-success',
    red: 'bg-danger-soft text-danger',
    amber: 'bg-warning-soft text-warning',
    purple: 'bg-violet-soft text-violet',
};

const locale = document.documentElement.lang || undefined;
const meta = computed(() => props.widget.meta as unknown as MetricMeta);
const metric = computed(() => props.data as MetricData | null);
const range = computed(() => props.params.range ?? metric.value?.range ?? meta.value.default_range);

const linkTarget = computed(() => {
    const link = meta.value.link;

    if (!link) {
        return null;
    }

    return link.type === 'resource' ? { name: 'records.index', params: { resource: link.resource } } : link.url;
});

function format(value: number): string {
    return formatNumber(value, meta.value);
}

const formattedValue = computed(() => (metric.value?.value === null || metric.value?.value === undefined ? null : format(metric.value.value)));

const change = computed(() => {
    const value = metric.value?.change;

    if (!meta.value.compared || value === null || value === undefined) {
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

const previousText = computed(() =>
    metric.value?.previous === null || metric.value?.previous === undefined ? null : t('metric_previous', { value: format(metric.value.previous) }),
);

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
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    v-if="widget.icon"
                    class="flex size-8 flex-none items-center justify-center rounded-md"
                    :class="colorClasses[meta.color ?? ''] ?? 'bg-accent-soft text-accent'"
                >
                    <component :is="icon(widget.icon)" class="size-4" aria-hidden="true" />
                </span>
                <h2 class="min-w-0 text-sm font-medium text-muted">
                    <RouterLink v-if="linkTarget && typeof linkTarget === 'object'" :to="linkTarget" class="group inline-flex max-w-full items-center gap-1 hover:text-ink">
                        <span class="truncate">{{ widget.label }}</span>
                        <component :is="icon('arrow-right')" class="size-3.5 flex-none opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true" />
                    </RouterLink>
                    <a v-else-if="linkTarget" :href="linkTarget" class="group inline-flex max-w-full items-center gap-1 hover:text-ink">
                        <span class="truncate">{{ widget.label }}</span>
                        <component :is="icon('arrow-right')" class="size-3.5 flex-none opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true" />
                    </a>
                    <span v-else class="block truncate">{{ widget.label }}</span>
                </h2>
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

        <div v-else-if="!metric" class="flex flex-col gap-2" aria-hidden="true">
            <span class="h-8 w-28 animate-pulse rounded bg-line motion-reduce:animate-none" />
            <span v-if="meta.compared" class="h-4 w-36 animate-pulse rounded bg-line motion-reduce:animate-none" />
        </div>

        <div v-else :class="{ 'opacity-60 transition-opacity': loading }">
            <p class="text-3xl font-semibold tracking-tight text-ink tabular-nums">{{ formattedValue ?? t('metric_no_data') }}</p>
            <p v-if="change" class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs" :title="previousText ?? undefined">
                <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 font-medium" :class="change.classes" aria-hidden="true">
                    <component :is="icon(change.icon)" class="size-3.5" />
                    {{ change.text }}
                </span>
                <span class="text-muted" aria-hidden="true">{{ t('metric_compared') }}</span>
                <span class="sr-only">{{ change.sentence }}. {{ previousText }}</span>
            </p>
        </div>

        <p v-if="widget.help" class="mt-auto text-xs text-muted">{{ widget.help }}</p>
    </article>
</template>
