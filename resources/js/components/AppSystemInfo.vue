<script setup lang="ts">
import { Check, ChevronDown, CircleArrowUp, Copy, ExternalLink, Info, ShieldAlert, ShieldCheck, TriangleAlert } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';
import AppButton from '@/components/AppButton.vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { showNotice } from '@/lib/state';
import type { PackageUpdate, SecurityReport, SystemInfo, SystemInfoGroup } from '@/types';

/**
 * The top bar's system information button and its panel, for every admin while roles are off, and only super admins while they are on.
 * It draws nothing for anyone else, and the server checks again when the panel opens.
 */
const isAvailable = window.AdminConfig.systemInfo === true;

const isOpen = ref(false);
const groups = ref<SystemInfoGroup[] | null>(null);
/** Newer releases, which arrive after the rows. */
const updates = ref<PackageUpdate[]>([]);
/** Known vulnerabilities, null until they arrive. */
const checksSecurity = ref(false);
const security = ref<SecurityReport | null>(null);
const errorMessage = ref<string | null>(null);
const isCopied = ref(false);
const wrapper = ref<HTMLElement>();
const button = ref<HTMLButtonElement>();
const panel = ref<HTMLElement>();
const panelId = useId();

/** Read on every opening, because the time, disk space and settings change. The last answer stays until the new one arrives. */
async function load(): Promise<void> {
    errorMessage.value = null;

    try {
        const info = await api.systemInfo();

        groups.value = info.data;

        checksSecurity.value = info.checks_security === true;
        loadChecks(info);
    } catch (error) {
        groups.value = null;
        errorMessage.value = (error as ApiError).message;
    }
}

/**
 * One after the other, never together: both count against the route limits in the cache, and SQLite, the default
 * database of a new Laravel app, refuses one of two writes at once.
 */
async function loadChecks(info: SystemInfo): Promise<void> {
    if (info.checks_security) {
        await loadSecurity();
    }

    if (info.checks_updates) {
        await loadUpdates();
    }
}

/** The rows are useful without it, so a failed request shows nothing. */
async function loadUpdates(): Promise<void> {
    updates.value = await api.packageUpdates().catch(() => []);
}

/** A failed request says so, because silence would read as no vulnerabilities. */
async function loadSecurity(): Promise<void> {
    security.value = await api.securityReport().catch((): SecurityReport => ({ status: 'unknown', checked: 0, skipped: 0, advisories: 0, packages: [] }));
}

function securityText(report: SecurityReport): string {
    return t(`system_info_security_${report.status}`, { checked: report.checked, count: report.advisories, packages: report.packages.length });
}

const severityText = (severity: string | null): string => t(`system_info_security_severity_${severity ?? 'none'}`);
const severityClass = (severity: string | null): string =>
    severity === 'critical' || severity === 'high' ? 'bg-danger-soft text-danger' : severity === 'medium' ? 'bg-warning-soft text-warning' : 'bg-raised text-muted';

/** The security section as text, for the copied report. */
function securityLines(report: SecurityReport): string[] {
    return [
        t('system_info_security'),
        securityText(report),
        ...report.packages.flatMap((item) => [
            `${item.name} ${item.version}`,
            ...item.advisories.map((advisory) => `- ${[severityText(advisory.severity), advisory.title, advisory.cve, advisory.link].filter(Boolean).join(', ')}`),
        ]),
    ];
}

const sectionsStorageKey = 'admin-system-info-sections';
/** Closed until opened, because its list can be long and its badge already shows the count. */
const closedByDefault = ['security'];
/** The sections opened or closed in this browser, by key. */
const sections = ref<Record<string, boolean>>(rememberedSections());

/** Storage can be unavailable, such as in a private window, so failures read as no choice. */
function rememberedSections(): Record<string, boolean> {
    try {
        const stored: unknown = JSON.parse(window.localStorage.getItem(sectionsStorageKey) ?? '{}');

        return stored !== null && typeof stored === 'object' ? (stored as Record<string, boolean>) : {};
    } catch {
        return {};
    }
}

const isSectionOpen = (key: string): boolean => sections.value[key] ?? !closedByDefault.includes(key);

function toggleSection(key: string): void {
    sections.value = { ...sections.value, [key]: !isSectionOpen(key) };

    try {
        window.localStorage.setItem(sectionsStorageKey, JSON.stringify(sections.value));
    } catch {
        // The choice still applies until the page reloads.
    }
}

const updatesOf = (key: string): PackageUpdate[] => updates.value.filter((update) => update.key === key);
const isNewer = (update: PackageUpdate): boolean => update.status === 'update' || update.status === 'major';
const updateText = (update: PackageUpdate): string => t(`system_info_updates_${update.status}`, { version: update.version });

async function openPanel(): Promise<void> {
    isOpen.value = true;
    isCopied.value = false;
    document.addEventListener('pointerdown', onDocumentPointerdown);
    load();
    await nextTick();
    panel.value?.focus();
}

function closePanel(returnFocus = true): void {
    if (!isOpen.value) {
        return;
    }

    isOpen.value = false;
    document.removeEventListener('pointerdown', onDocumentPointerdown);

    if (returnFocus) {
        button.value?.focus();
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

/** Tabbing out of the panel closes it, so it never stays open over the page. */
function onPanelFocusout(event: FocusEvent): void {
    const target = event.relatedTarget as Node | null;

    if (target && !panel.value?.contains(target) && !wrapper.value?.contains(target)) {
        closePanel(false);
    }
}

/** Copy every row as plain text, for a bug report. */
async function copyAll(): Promise<void> {
    const blocks = (groups.value ?? []).map((group) => [group.label, ...group.items.map((item) => [`${item.label}: ${item.value ?? t('system_info_unknown')}`, ...updatesOf(item.key).map((update) => `(${updateText(update)})`)].join(' '))].join('\n'));

    if (checksSecurity.value && security.value) {
        blocks.push(securityLines(security.value).join('\n'));
    }

    const text = blocks.join('\n\n');

    try {
        // Undefined outside HTTPS and localhost, which lands in the catch.
        await navigator.clipboard.writeText(text);
        isCopied.value = true;
    } catch {
        showNotice(t('system_info_copy_failed'), 'error');
    }
}

onBeforeUnmount(() => closePanel(false));
</script>

<template>
    <div v-if="isAvailable" ref="wrapper" class="relative flex-none" data-system-info>
        <button
            ref="button"
            type="button"
            class="inline-flex size-[2.375rem] cursor-pointer items-center justify-center rounded-md border border-line bg-surface text-muted shadow-control transition-colors hover:bg-raised hover:text-ink"
            :aria-label="t('system_info')"
            :title="t('system_info')"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            :aria-controls="isOpen ? panelId : undefined"
            @click="togglePanel"
        >
            <Info class="size-4" aria-hidden="true" />
        </button>

        <AppPopoverLayer v-slot="{ floating }" :open="isOpen" :anchor="wrapper" level="menu">
            <div
                v-if="isOpen"
                :id="panelId"
                ref="panel"
                role="dialog"
                tabindex="-1"
                :aria-label="t('system_info')"
                :aria-busy="groups === null && errorMessage === null"
                class="flex flex-col rounded-lg bg-overlay text-sm text-ink shadow-overlay outline-none"
                :class="floating ? 'w-80 max-w-full flex-none' : 'absolute top-full right-0 z-40 mt-1 max-h-[calc(100dvh-5rem)] w-96 overflow-y-auto'"
                data-system-info-panel
                @keydown.esc.prevent.stop="closePanel()"
                @focusout="onPanelFocusout"
            >
                <div class="flex min-h-12 items-center justify-between gap-3 border-b border-line px-4 py-2">
                    <h2 class="font-medium">{{ t('system_info') }}</h2>
                    <AppButton v-if="groups" @click="copyAll">
                        <component :is="isCopied ? Check : Copy" class="size-4" aria-hidden="true" />
                        <span aria-live="polite">{{ t(isCopied ? 'system_info_copied' : 'copy') }}</span>
                    </AppButton>
                </div>

                <div v-if="errorMessage" class="flex flex-col items-start gap-3 p-4" role="alert">
                    <p class="text-danger">{{ errorMessage }}</p>
                    <AppButton @click="load">{{ t('widget_retry') }}</AppButton>
                </div>

                <div v-else-if="groups === null" class="flex flex-col gap-3 p-4" role="status">
                    <span class="sr-only">{{ t('loading_named', { name: t('system_info') }) }}</span>
                    <span v-for="row in 8" :key="row" class="h-4 animate-pulse rounded bg-raised motion-reduce:animate-none" aria-hidden="true" />
                </div>

                <template v-else>
                    <section v-if="checksSecurity" class="border-b border-line" data-system-info-security>
                        <h3>
                            <button
                                type="button"
                                class="flex w-full cursor-pointer items-center gap-2 px-4 py-3 text-left text-xs font-medium text-muted transition-colors hover:text-ink"
                                :aria-expanded="isSectionOpen('security')"
                                :aria-controls="`${panelId}-${'security'}`"
                                @click="toggleSection('security')"
                            >
                                <ChevronDown class="size-3.5 flex-none transition-transform motion-reduce:transition-none" :class="{ '-rotate-90': !isSectionOpen('security') }" aria-hidden="true" />
                                <span class="flex-1">{{ t('system_info_security') }}</span>
                                <span
                                    v-if="security?.status === 'vulnerable'"
                                    class="min-w-5 flex-none rounded-full bg-danger-soft px-1.5 py-0.5 text-center font-medium text-danger tabular-nums"
                                    :title="securityText(security)"
                                    data-security-count
                                >
                                    <span aria-hidden="true">{{ security.advisories }}</span>
                                    <span class="sr-only">{{ securityText(security) }}</span>
                                </span>
                                <span v-else-if="security?.status === 'safe'" class="flex-none text-success" :title="securityText(security)">
                                    <ShieldCheck class="size-4" aria-hidden="true" />
                                    <span class="sr-only">{{ securityText(security) }}</span>
                                </span>
                                <span v-else class="flex-none">{{ security ? t('system_info_unknown') : '…' }}</span>
                            </button>
                        </h3>
                        <div v-show="isSectionOpen('security')" :id="`${panelId}-security`" class="px-4 pb-3">
                            <p
                                class="flex items-start gap-1.5"
                                :class="security?.status === 'vulnerable' ? 'font-medium text-danger' : security?.status === 'safe' ? 'text-success' : 'text-muted'"
                                role="status"
                                :data-security-status="security?.status"
                            >
                                <component :is="security?.status === 'safe' ? ShieldCheck : ShieldAlert" v-if="security" class="mt-0.5 size-4 flex-none" aria-hidden="true" />
                                {{ security ? securityText(security) : `${t('system_info_security_checking')}…` }}
                            </p>
                            <details v-for="item in security?.packages ?? []" :key="item.name" class="group mt-2">
                                <summary class="flex cursor-pointer list-none items-center gap-2 rounded [&::-webkit-details-marker]:hidden">
                                    <ChevronDown class="size-3.5 flex-none -rotate-90 text-muted transition-transform group-open:rotate-0 motion-reduce:transition-none" aria-hidden="true" />
                                    <span class="min-w-0 flex-1 break-words">
                                        {{ item.name }} <span class="text-muted">{{ item.version }}</span>
                                        <span v-if="item.dev" class="block text-xs text-muted">{{ t('system_info_security_dev') }}</span>
                                    </span>
                                    <span class="flex-none rounded px-1.5 py-0.5 text-xs font-medium" :class="severityClass(item.advisories[0]?.severity ?? null)">{{ severityText(item.advisories[0]?.severity ?? null) }}</span>
                                    <span class="min-w-5 flex-none rounded-full bg-raised px-1.5 py-0.5 text-center text-xs text-muted tabular-nums">{{ item.advisories.length }}</span>
                                </summary>
                                <ul class="mt-1.5 ml-5.5 flex flex-col gap-2 text-xs">
                                    <li v-for="(advisory, index) in item.advisories" :key="index" class="break-words">
                                        <a v-if="advisory.link" :href="advisory.link" target="_blank" rel="noopener noreferrer" class="text-accent hover:underline">
                                            {{ advisory.title }}
                                            <ExternalLink class="inline size-3" aria-hidden="true" />
                                        </a>
                                        <span v-else>{{ advisory.title }}</span>
                                        <span class="block text-muted">{{ [severityText(advisory.severity), advisory.cve].filter(Boolean).join(' · ') }}</span>
                                    </li>
                                </ul>
                            </details>
                            <p v-if="security && security.skipped > 0" class="mt-1.5 text-xs text-muted">{{ t('system_info_security_skipped', { count: security.skipped }) }}</p>
                        </div>
                    </section>

                    <section v-for="group in groups" :key="group.key" class="border-b border-line last:border-b-0" :data-system-info-group="group.key">
                        <h3>
                            <button
                                type="button"
                                class="flex w-full cursor-pointer items-center gap-2 px-4 py-3 text-left text-xs font-medium text-muted transition-colors hover:text-ink"
                                :aria-expanded="isSectionOpen(group.key)"
                                :aria-controls="`${panelId}-${group.key}`"
                                @click="toggleSection(group.key)"
                            >
                                <ChevronDown class="size-3.5 flex-none transition-transform motion-reduce:transition-none" :class="{ '-rotate-90': !isSectionOpen(group.key) }" aria-hidden="true" />
                                <span class="flex-1">{{ group.label }}</span>
                                <TriangleAlert v-if="!isSectionOpen(group.key) && group.items.some((item) => item.warning)" class="size-4 flex-none text-warning" aria-hidden="true" />
                            </button>
                        </h3>
                        <dl v-show="isSectionOpen(group.key)" :id="`${panelId}-${group.key}`" class="flex flex-col gap-1.5 px-4 pb-3">
                            <div v-for="item in group.items" :key="item.key" :data-system-info-item="item.key">
                                <div class="flex items-baseline justify-between gap-4">
                                    <dt class="flex-none text-muted">{{ item.label }}</dt>
                                    <dd class="min-w-0 text-right break-words tabular-nums" :class="item.warning ? 'font-medium text-warning' : ''">{{ item.value ?? t('system_info_unknown') }}</dd>
                                </div>
                                <dd
                                    v-for="update in updatesOf(item.key)"
                                    :key="update.status"
                                    class="mt-0.5 flex items-center justify-end gap-1 text-xs"
                                    :class="isNewer(update) ? 'font-medium text-accent' : 'text-muted'"
                                    :data-package-update="update.status"
                                >
                                    <CircleArrowUp v-if="isNewer(update)" class="size-3.5 flex-none" aria-hidden="true" />
                                    {{ updateText(update) }}
                                    <template v-if="update.notes_url && update.version">
                                        <span aria-hidden="true">·</span>
                                        <a
                                            :href="update.notes_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="underline decoration-current/40 underline-offset-2 hover:decoration-current"
                                            :aria-label="t('system_info_updates_notes_label', { version: update.version })"
                                            data-release-notes
                                        >{{ t('system_info_updates_notes') }}</a>
                                    </template>
                                </dd>
                                <dd v-if="item.warning" class="mt-1 flex items-start gap-1.5 text-xs text-warning">
                                    <TriangleAlert class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />
                                    {{ item.warning }}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </template>
            </div>
        </AppPopoverLayer>
    </div>
</template>
