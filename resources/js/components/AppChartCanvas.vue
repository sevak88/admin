<script setup lang="ts">
import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    type ChartConfiguration,
    DoughnutController,
    Filler,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { formatNumber, type NumberFormat } from '@/lib/numbers';

/**
 * Draws one chart with Chart.js. It is built into dist/admin-charts.js, apart from admin.js,
 * and AppChart loads it, so pages without charts never download Chart.js.
 *
 * Colours come from the admin's theme variables, and are read again when the theme changes.
 */
Chart.register(ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip);

const props = defineProps<{
    type: 'line' | 'area' | 'bar' | 'horizontal-bar' | 'donut';
    labels: string[];
    values: (number | null)[];
    /** One palette colour for the series, or one per value for a donut or bars. */
    colors: (string | null)[];
    seriesLabel: string;
    numberFormat: NumberFormat;
}>();

/** Theme variables per palette colour, matching Select::BADGE_COLORS. */
const paletteVariables: Record<string, string> = {
    blue: '--admin-accent',
    green: '--admin-success',
    amber: '--admin-warning',
    purple: '--admin-violet',
    red: '--admin-danger',
    gray: '--admin-muted',
    'chart-1': '--admin-chart-1',
    'chart-2': '--admin-chart-2',
    'chart-3': '--admin-chart-3',
    'chart-4': '--admin-chart-4',
    'chart-5': '--admin-chart-5',
    'chart-6': '--admin-chart-6',
    'chart-7': '--admin-chart-7',
    'chart-8': '--admin-chart-8',
};

/** The order colours are given to donut segments without one. */
/** Colours series without one take in turn: eight chart colours, apart from the badge colours hosts name. */
const cycle = ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'chart-5', 'chart-6', 'chart-7', 'chart-8'];

const canvas = ref<HTMLCanvasElement>();
let chart: Chart | null = null;
let themeObserver: MutationObserver | null = null;
const darkScheme = window.matchMedia('(prefers-color-scheme: dark)');
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function variable(name: string): string {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

function paletteColor(name: string | null, index: number): string {
    return variable(paletteVariables[name ?? ''] ?? paletteVariables[cycle[index % cycle.length]]);
}

/** Canvas has no colour-mix, so build a translucent fill from the hex theme colour. */
function translucent(color: string, alpha: number): string {
    const hex = color.replace('#', '');

    if (!/^[0-9a-f]{6}$/i.test(hex)) {
        return color;
    }

    const [red, green, blue] = [0, 2, 4].map((offset) => Number.parseInt(hex.slice(offset, offset + 2), 16));

    return `rgba(${red}, ${green}, ${blue}, ${alpha})`;
}

function configuration(): ChartConfiguration {
    const ink = variable('--admin-muted');
    const grid = variable('--admin-line');
    const surface = variable('--admin-surface');
    const format = (value: number | string): string => (typeof value === 'number' ? formatNumber(value, props.numberFormat) : value);
    const tooltip = {
        callbacks: {
            label: (item: { parsed: number | { x: number; y: number } }) => {
                const parsed = item.parsed;
                const value = typeof parsed === 'number' ? parsed : props.type === 'horizontal-bar' ? parsed.x : parsed.y;

                return ` ${format(value)}`;
            },
        },
    };

    if (props.type === 'donut') {
        const donut: ChartConfiguration<'doughnut'> = {
            type: 'doughnut',
            data: {
                labels: props.labels,
                datasets: [
                    {
                        label: props.seriesLabel,
                        data: props.values.map((value) => value ?? 0),
                        backgroundColor: props.values.map((_, index) => paletteColor(props.colors[index] ?? null, index)),
                        borderColor: surface,
                        borderWidth: 2,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: reducedMotion.matches ? false : undefined,
                cutout: '62%',
                plugins: { tooltip },
            },
        };

        return donut as unknown as ChartConfiguration;
    }

    const isHorizontal = props.type === 'horizontal-bar';
    const isBar = props.type === 'bar' || isHorizontal;
    const seriesColor = paletteColor(props.colors[0] ?? 'blue', 0);
    const valueAxis = { beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { color: ink, callback: format, maxTicksLimit: 6 } };
    const labelAxis = { grid: { display: false }, border: { color: grid }, ticks: { color: ink, maxRotation: 0, autoSkipPadding: 12 } };

    return {
        type: isBar ? 'bar' : 'line',
        data: {
            labels: props.labels,
            datasets: [
                {
                    label: props.seriesLabel,
                    data: props.values,
                    borderColor: seriesColor,
                    backgroundColor: isBar
                        ? isHorizontal
                            ? props.values.map((_, index) => paletteColor(props.colors[index] ?? null, index))
                            : seriesColor
                        : translucent(seriesColor, 0.16),
                    fill: props.type === 'area',
                    tension: 0.3,
                    pointRadius: props.values.length > 40 ? 0 : 2.5,
                    pointHoverRadius: 4,
                    borderWidth: isBar ? 0 : 2,
                    borderRadius: isBar ? 3 : 0,
                    maxBarThickness: 32,
                    spanGaps: false,
                },
            ],
        },
        options: {
            indexAxis: isHorizontal ? 'y' : 'x',
            responsive: true,
            maintainAspectRatio: false,
            animation: reducedMotion.matches ? false : undefined,
            interaction: { mode: 'index', intersect: false },
            scales: isHorizontal ? { x: valueAxis, y: labelAxis } : { x: labelAxis, y: valueAxis },
            plugins: { tooltip },
        },
    } as ChartConfiguration;
}

function draw(): void {
    chart?.destroy();
    chart = canvas.value ? new Chart(canvas.value, configuration()) : null;
}

watch(() => [props.type, props.labels, props.values, props.colors, props.numberFormat], draw, { deep: true });

onMounted(() => {
    draw();

    // The theme toggle sets data-theme on <html>, and the system setting applies without one.
    themeObserver = new MutationObserver(draw);
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    darkScheme.addEventListener('change', draw);
});

onBeforeUnmount(() => {
    themeObserver?.disconnect();
    darkScheme.removeEventListener('change', draw);
    chart?.destroy();
    chart = null;
});
</script>

<template>
    <canvas ref="canvas" aria-hidden="true" />
</template>
