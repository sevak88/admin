<script setup lang="ts">
import { type Component, onMounted, shallowRef } from 'vue';
import { loadChartCanvas } from '@/lib/charts';
import { t } from '@/lib/i18n';
import { formatNumber, type NumberFormat } from '@/lib/numbers';

/**
 * A chart, drawn by Chart.js from dist/admin-charts.js, which loads on first use.
 *
 * The canvas is hidden from screen readers, which read a table of the same data instead,
 * so the chart is understandable before, without and after the script loads.
 */
const props = withDefaults(
    defineProps<{
        type: 'line' | 'area' | 'bar' | 'horizontal-bar' | 'donut';
        labels: string[];
        values: (number | null)[];
        /** A palette colour from Select::BADGE_COLORS for the series, or one per value for a donut or bars. */
        colors?: (string | null)[];
        /** Names the data, such as the widget label, for the table caption and tooltips. */
        label: string;
        numberFormat?: NumberFormat;
        /** Height of the chart area, as a Tailwind height class. */
        heightClass?: string;
    }>(),
    { colors: () => [], numberFormat: () => ({}), heightClass: 'h-56' },
);

const canvas = shallowRef<Component | null>(null);
const failed = shallowRef(false);

onMounted(async () => {
    try {
        canvas.value = await loadChartCanvas();
    } catch {
        failed.value = true;
    }
});

const text = (value: number | null): string => (value === null ? '–' : formatNumber(value, props.numberFormat));
</script>

<template>
    <div class="relative">
        <div :class="heightClass">
            <component
                :is="canvas"
                v-if="canvas"
                :type="type"
                :labels="labels"
                :values="values"
                :colors="colors"
                :series-label="label"
                :number-format="numberFormat"
            />
            <p v-else-if="failed" class="flex h-full items-center justify-center text-sm text-muted" aria-hidden="true">{{ t('chart_failed') }}</p>
            <div v-else class="h-full animate-pulse rounded-md bg-raised motion-reduce:animate-none" aria-hidden="true" />
        </div>
        <!-- Tables do not clip their caption, so the wrapper hides it. -->
        <div class="sr-only">
            <table>
                <caption>{{ t('chart_data', { name: label }) }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('chart_label') }}</th>
                        <th scope="col">{{ t('chart_value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(rowLabel, index) in labels" :key="index">
                        <th scope="row">{{ rowLabel }}</th>
                        <td>{{ text(values[index] ?? null) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
