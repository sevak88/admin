<script setup lang="ts">
import { Download } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import AppButton from '@/components/AppButton.vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { formatNumber } from '@/lib/numbers';
import { showNotice } from '@/lib/state';
import type { ExportDefinition } from '@/types';

/**
 * The list's Export button, from Resource::export(). A panel picks the format
 * and the rows: the visible page, or every record matching the search and filters.
 */
const props = defineProps<{
    uriKey: string;
    /** The resource's plural label, for the panel's accessible name. */
    label: string;
    definition: ExportDefinition;
    /** The list's query: search, filters, sort, page and page size. */
    query: URLSearchParams;
    /** The number of rows on the visible page. */
    visibleCount: number;
    /** The number of matching records, or null while the list loads. */
    total: number | null;
}>();

type ExportScope = 'visible' | 'all';

const formatStorageKey = 'admin-export-format';
const panelWidth = 288;

const isOpen = ref(false);
const isExporting = ref(false);
const wrapper = ref<HTMLElement>();
const panel = ref<HTMLElement>();
const panelPosition = ref({ top: 0, left: 0, width: panelWidth });
const chosenFormat = ref(rememberedFormat());
const chosenScope = ref<ExportScope>('all');
const panelId = useId();

/** The format remembered in this browser, when the resource still offers it, or the first one. */
const format = computed<string>(() => {
    const chosen = chosenFormat.value;

    return chosen !== null && props.definition.formats.some((candidate) => candidate.key === chosen) ? chosen : (props.definition.formats[0]?.key ?? 'csv');
});
const isOverLimit = computed(() => props.total !== null && props.total > props.definition.max_rows);
const scope = computed<ExportScope>(() => (isOverLimit.value ? 'visible' : chosenScope.value));
const scopes = computed(() => [
    { key: 'visible' as const, label: t('export_visible'), hint: t('export_count', { count: formatNumber(props.visibleCount) }), disabled: false },
    {
        key: 'all' as const,
        label: t('export_all'),
        hint: isOverLimit.value ? t('export_over_limit', { max: formatNumber(props.definition.max_rows) }) : t('export_count', { count: props.total === null ? '…' : formatNumber(props.total) }),
        disabled: isOverLimit.value,
    },
]);

/**
 * Storage can be unavailable, such as in a private window, so failures read as no choice.
 */
function rememberedFormat(): string | null {
    try {
        return window.localStorage.getItem(formatStorageKey);
    } catch {
        return null;
    }
}

function chooseFormat(key: string): void {
    chosenFormat.value = key;

    try {
        window.localStorage.setItem(formatStorageKey, key);
    } catch {
        // The choice still applies until the page reloads.
    }
}

/**
 * The panel is fixed to the viewport and kept on screen, because the button can sit at either edge at phone width.
 */
function placePanel(): void {
    const bounds = wrapper.value?.getBoundingClientRect();

    if (!bounds) {
        return;
    }

    const width = Math.min(panelWidth, window.innerWidth - 16);
    const left = Math.min(Math.max(8, bounds.right - width), window.innerWidth - width - 8);

    panelPosition.value = { top: bounds.bottom + 4, left, width };
}

async function openPanel(): Promise<void> {
    placePanel();
    isOpen.value = true;
    document.addEventListener('pointerdown', onDocumentPointerdown);
    window.addEventListener('scroll', onViewportChange, { capture: true, passive: true });
    window.addEventListener('resize', onViewportChange);
    await nextTick();
    panel.value?.querySelector<HTMLInputElement>('input:checked')?.focus();
}

function closePanel(returnFocus = true): void {
    if (!isOpen.value) {
        return;
    }

    isOpen.value = false;
    document.removeEventListener('pointerdown', onDocumentPointerdown);
    window.removeEventListener('scroll', onViewportChange, { capture: true });
    window.removeEventListener('resize', onViewportChange);

    if (returnFocus) {
        wrapper.value?.querySelector<HTMLButtonElement>('button')?.focus();
    }
}

function togglePanel(): void {
    if (isOpen.value) {
        closePanel();
    } else {
        openPanel();
    }
}

function onDocumentPointerdown(event: PointerEvent): void {
    const target = event.target as Node;

    if (!panel.value?.contains(target) && !wrapper.value?.contains(target)) {
        closePanel(false);
    }
}

function onViewportChange(event: Event): void {
    if (event.type === 'scroll' && panel.value?.contains(event.target as Node)) {
        return;
    }

    closePanel(false);
}

/**
 * Escape closes the panel and returns focus to the button. Tab moves out of it, and a click outside closes it.
 */
function onPanelKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        closePanel();
    }
}

async function download(): Promise<void> {
    if (isExporting.value) {
        return;
    }

    isExporting.value = true;

    const query = new URLSearchParams(props.query);

    query.set('format', format.value);
    query.set('scope', scope.value);

    // An export of all matching records has no page.
    if (scope.value === 'all') {
        query.delete('page');
    }

    try {
        const fileName = await api.exportRecords(props.uriKey, query);

        closePanel();
        showNotice(t('action_downloaded', { file: fileName }));
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isExporting.value = false;
    }
}

onBeforeUnmount(() => closePanel(false));
</script>

<template>
    <div ref="wrapper" class="inline-flex" data-export>
        <AppButton :disabled="isExporting || total === 0" :aria-expanded="isOpen" :aria-controls="isOpen ? panelId : undefined" aria-haspopup="dialog" @click="togglePanel">
            <Download class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': isExporting }" aria-hidden="true" />
            {{ t('export') }}
        </AppButton>
        <AppPopoverLayer v-slot="{ floating }" :open="isOpen" :anchor="wrapper" level="menu" teleport="always">
            <div
                v-if="isOpen"
                :id="panelId"
                ref="panel"
                role="dialog"
                :aria-label="t('export_named', { name: label.toLowerCase() })"
                class="flex flex-col gap-4 rounded-lg bg-overlay p-4 text-sm text-ink shadow-overlay"
                :class="floating ? 'w-72 max-w-full' : 'fixed z-40'"
                :style="floating ? undefined : { top: `${panelPosition.top}px`, left: `${panelPosition.left}px`, width: `${panelPosition.width}px` }"
                data-export-panel
                @keydown="onPanelKeydown"
            >
                <fieldset v-if="definition.formats.length > 1" class="flex flex-col gap-2">
                    <legend class="mb-2 text-xs font-medium text-muted">{{ t('export_format') }}</legend>
                    <label v-for="option in definition.formats" :key="option.key" class="flex cursor-pointer items-center gap-2">
                        <input
                            type="radio"
                            :name="`${panelId}-format`"
                            :value="option.key"
                            :checked="format === option.key"
                            class="size-4 flex-none accent-accent"
                            @change="chooseFormat(option.key)"
                        />
                        {{ option.label }}
                    </label>
                </fieldset>

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-2 text-xs font-medium text-muted">{{ t('export_rows') }}</legend>
                    <label
                        v-for="option in scopes"
                        :key="option.key"
                        class="flex items-start gap-2"
                        :class="option.disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'"
                    >
                        <input
                            type="radio"
                            :name="`${panelId}-scope`"
                            :value="option.key"
                            :checked="scope === option.key"
                            :disabled="option.disabled"
                            :aria-describedby="`${panelId}-scope-${option.key}`"
                            class="mt-0.5 size-4 flex-none accent-accent"
                            @change="chosenScope = option.key"
                        />
                        <span class="flex flex-col">
                            <span>{{ option.label }}</span>
                            <span :id="`${panelId}-scope-${option.key}`" class="text-xs text-muted">{{ option.hint }}</span>
                        </span>
                    </label>
                </fieldset>

                <AppButton variant="primary" class="justify-center" :disabled="isExporting" :aria-busy="isExporting" @click="download">
                    <Download class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': isExporting }" aria-hidden="true" />
                    {{ t('export_download_format', { format: definition.formats.find((option) => option.key === format)?.label ?? '' }) }}
                </AppButton>

                <p v-if="isExporting" class="sr-only" role="status">{{ t('export_running', { name: label.toLowerCase() }) }}</p>
            </div>
        </AppPopoverLayer>
    </div>
</template>
