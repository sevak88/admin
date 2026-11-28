<script setup lang="ts">
import { ChevronRight, Download, LoaderCircle, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppButton from '@/components/AppButton.vue';
import AppSelect from '@/components/AppSelect.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { formatFileSize } from '@/lib/numbers';
import { showNotice } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import type { LogEntry, LogFile } from '@/types';

/**
 * The log files screen from admin.logs: one file at a time, newest entries first, with download and delete.
 * The file is in the URL, and without one the most recently changed file opens.
 */
const route = useRoute();
const router = useRouter();
const isAvailable = window.AdminConfig.logs !== null;

const files = ref<LogFile[]>([]);
const canDelete = ref(false);
const isLoadingFiles = ref(true);
const filesError = ref<string | null>(null);

const entries = ref<LogEntry[]>([]);
const next = ref<number | null>(null);
const isLoadingEntries = ref(false);
const entriesError = ref<string | null>(null);

const isDownloading = ref(false);
const isConfirmingDelete = ref(false);
const isDeleting = ref(false);

const selectedName = computed(() => (typeof route.params.file === 'string' ? route.params.file : ''));
const selectedFile = computed(() => files.value.find((file) => file.name === selectedName.value) ?? null);
const fileOptions = computed(() => files.value.map((file) => ({ value: file.name, label: file.name })));

const locale = document.documentElement.lang || undefined;
const dateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });
const dayFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'full' });

/** Entries whose full text and details are open, by offset. */
const expanded = ref(new Set<number>());

/**
 * Colours by Monolog level, as a stripe and a label: red for errors and worse, amber for warnings, the accent for notices and info.
 */
const levelTone = (level: string | null): { stripe: string; text: string } => {
    if (level !== null && ['emergency', 'alert', 'critical', 'error'].includes(level)) {
        return { stripe: 'border-l-danger', text: 'text-danger' };
    }

    if (level === 'warning') {
        return { stripe: 'border-l-warning', text: 'text-warning' };
    }

    return level === 'notice' || level === 'info' ? { stripe: 'border-l-accent', text: 'text-accent' } : { stripe: 'border-l-line', text: 'text-muted' };
};

const levelLabel = (level: string | null): string => (level === null ? t('logs_no_level') : level);

/** The time of day from a Monolog date, such as 19:14:41 from 2026-11-22 19:14:41 or an ISO date. */
const timeOf = (date: string | null): string => date?.slice(11, 19) ?? '';

/**
 * Entries with a day heading before the first entry of each day, so rows only need the time.
 * Dates are formatted from their own parts, because the log's timezone is unknown here.
 */
const rows = computed(() => {
    let previousDay: string | null = null;

    return entries.value.map((entry) => {
        const day = entry.date?.slice(0, 10) ?? null;
        const startsDay = day !== null && day !== previousDay;

        if (day !== null) {
            previousDay = day;
        }

        const [year, month, date] = (day ?? '').split('-').map(Number);

        return { entry, dayLabel: startsDay ? dayFormat.format(new Date(year, month - 1, date)) : null };
    });
});

/**
 * Toggle from a click on the row, but not when the click ended a text selection, so the message can be copied.
 */
function toggleUnlessSelecting(offset: number): void {
    if ((window.getSelection()?.toString() ?? '') !== '') {
        return;
    }

    toggle(offset);
}

function toggle(offset: number): void {
    const next = new Set(expanded.value);

    if (!next.delete(offset)) {
        next.add(offset);
    }

    expanded.value = next;
}

async function loadFiles(): Promise<void> {
    isLoadingFiles.value = true;
    filesError.value = null;

    try {
        const response = await api.logFiles();

        files.value = response.data;
        canDelete.value = response.abilities.delete;
    } catch (error) {
        filesError.value = (error as ApiError).message;
    } finally {
        isLoadingFiles.value = false;
    }
}

/**
 * Open the newest file when none is chosen, or the chosen one no longer exists.
 */
async function showDefaultFile(): Promise<void> {
    if (selectedFile.value === null && files.value.length > 0) {
        await router.replace({ name: 'logs', params: { file: files.value[0].name } });
    }
}

async function loadEntries(before: number | null = null): Promise<void> {
    if (selectedFile.value === null) {
        entries.value = [];
        next.value = null;

        return;
    }

    const file = selectedFile.value.name;

    isLoadingEntries.value = true;
    entriesError.value = null;

    if (before === null) {
        entries.value = [];
        next.value = null;
        expanded.value = new Set();
    }

    try {
        const response = await api.logEntries(file, before);

        // Ignore an answer for a file that is no longer open.
        if (file === selectedName.value) {
            entries.value = before === null ? response.data : [...entries.value, ...response.data];
            next.value = response.next;
        }
    } catch (error) {
        entriesError.value = (error as ApiError).message;
    } finally {
        isLoadingEntries.value = false;
    }
}

function chooseFile(value: unknown): void {
    if (typeof value === 'string' && value !== selectedName.value) {
        void router.push({ name: 'logs', params: { file: value } });
    }
}

async function download(): Promise<void> {
    if (selectedFile.value === null) {
        return;
    }

    isDownloading.value = true;

    try {
        await api.downloadLogFile(selectedFile.value.name);
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDownloading.value = false;
    }
}

async function deleteFile(): Promise<void> {
    if (selectedFile.value === null) {
        return;
    }

    const name = selectedFile.value.name;

    isDeleting.value = true;

    try {
        await api.deleteLogFile(name);
        isConfirmingDelete.value = false;
        showNotice(t('logs_deleted', { file: name }));
        await loadFiles();
        await router.replace({ name: 'logs', params: files.value.length > 0 ? { file: files.value[0].name } : {} });
    } catch (error) {
        isConfirmingDelete.value = false;
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDeleting.value = false;
    }
}

watch(
    selectedName,
    async () => {
        if (!isAvailable) {
            return;
        }

        if (files.value.length === 0 && filesError.value === null) {
            await loadFiles();
        }

        await showDefaultFile();
        await loadEntries();
    },
    { immediate: true },
);
</script>

<template>
    <NotFoundPage v-if="!isAvailable" />
    <div v-else class="max-w-5xl">
        <h1 class="text-2xl font-semibold tracking-tight">{{ t('logs') }}</h1>

        <p v-if="filesError" role="alert" class="mt-4 text-sm text-danger">{{ filesError }}</p>
        <p v-else-if="isLoadingFiles" class="mt-4 text-sm text-muted" role="status">{{ t('logs_loading') }}</p>
        <div v-else-if="files.length === 0" class="mt-5 rounded-lg bg-surface px-5 py-4 text-sm text-muted shadow-card">{{ t('logs_none') }}</div>

        <template v-else>
            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="min-w-0 sm:w-80">
                    <AppSelect
                        :model-value="selectedName"
                        :options="fileOptions"
                        :clearable="false"
                        :aria-label="t('logs_file')"
                        input-id="admin-log-file"
                        @update:model-value="chooseFile"
                    />
                </div>
                <div v-if="selectedFile" class="flex min-w-0 flex-1 items-center gap-2">
                    <p class="min-w-0 flex-1 truncate text-sm text-muted" data-log-file-meta>
                        {{ t('logs_size', { size: formatFileSize(selectedFile.size), date: dateFormat.format(new Date(selectedFile.modified_at)) }) }}
                    </p>
                    <AppButton :disabled="isDownloading" :aria-label="t('logs_download')" :title="t('logs_download')" @click="download">
                        <Download class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': isDownloading }" aria-hidden="true" />
                        <span class="max-sm:hidden">{{ t('logs_download') }}</span>
                    </AppButton>
                    <AppButton v-if="canDelete" variant="danger" :aria-label="t('logs_delete')" :title="t('logs_delete')" @click="isConfirmingDelete = true">
                        <Trash2 class="size-4" aria-hidden="true" />
                        <span class="max-sm:hidden">{{ t('logs_delete') }}</span>
                    </AppButton>
                </div>
            </div>

            <section class="mt-4 overflow-hidden rounded-lg bg-surface shadow-card" :aria-label="selectedName" data-log-entries>
                <p v-if="entriesError" role="alert" class="px-5 py-4 text-sm text-danger">{{ entriesError }}</p>
                <p v-else-if="isLoadingEntries && entries.length === 0" class="px-5 py-4 text-sm text-muted" role="status">{{ t('logs_entries_loading') }}</p>
                <p v-else-if="entries.length === 0" class="px-5 py-4 text-sm text-muted">{{ t('logs_empty') }}</p>

                <ol v-else class="font-mono text-xs leading-5">
                    <li v-for="({ entry, dayLabel }, index) in rows" :key="entry.offset" data-log-entry>
                        <h2
                            v-if="dayLabel"
                            class="border-b border-line-soft bg-raised px-4 py-1.5 font-sans text-[11px] font-semibold tracking-wider text-muted uppercase sm:px-5"
                            :class="{ 'border-t': index > 0 }"
                        >
                            {{ dayLabel }}
                        </h2>
                        <!-- A div, not a button, so the message can be selected and copied. The chevron is the button for keyboards and screen readers. -->
                        <div
                            class="grid w-full cursor-pointer grid-cols-[auto_1fr_auto] items-baseline gap-x-3 border-l-[3px] py-2 pr-3 pl-[calc(1rem-3px)] transition-colors hover:bg-raised sm:grid-cols-[4.5rem_4.5rem_1fr_auto] sm:pl-[calc(1.25rem-3px)]"
                            :class="[levelTone(entry.level).stripe, { 'bg-raised': expanded.has(entry.offset) }]"
                            @click="toggleUnlessSelecting(entry.offset)"
                        >
                            <span class="text-[11px] font-semibold tracking-wider uppercase" :class="levelTone(entry.level).text">{{ levelLabel(entry.level) }}</span>
                            <time class="text-muted tabular-nums" :datetime="entry.date ?? undefined">{{ timeOf(entry.date) }}</time>
                            <button
                                type="button"
                                class="-m-1 flex-none cursor-pointer self-start rounded p-1 text-muted hover:text-ink sm:order-last"
                                :aria-expanded="expanded.has(entry.offset)"
                                :aria-controls="`log-entry-${entry.offset}`"
                                :aria-label="expanded.has(entry.offset) ? t('logs_hide_entry') : t('logs_show_entry')"
                                @click.stop="toggle(entry.offset)"
                            >
                                <ChevronRight
                                    class="size-4 transition-transform motion-reduce:transition-none"
                                    :class="{ 'rotate-90': expanded.has(entry.offset) }"
                                    aria-hidden="true"
                                />
                            </button>
                            <span
                                class="col-span-3 min-w-0 text-ink sm:col-span-1"
                                :class="expanded.has(entry.offset) ? 'cursor-text break-words whitespace-pre-wrap' : 'max-sm:line-clamp-2 sm:truncate'"
                            >{{ entry.message }}</span>
                        </div>
                        <div
                            v-if="expanded.has(entry.offset)"
                            :id="`log-entry-${entry.offset}`"
                            class="border-l-[3px] bg-raised pr-3 pb-3 pl-[calc(1rem-3px)] sm:pr-5 sm:pl-[calc(1.25rem-3px+9rem+1.5rem)]"
                            :class="levelTone(entry.level).stripe"
                        >
                            <p v-if="entry.environment || entry.date" class="font-sans text-muted">{{ [entry.environment, entry.date].filter(Boolean).join(' · ') }}</p>
                            <pre v-if="entry.details" class="mt-2 max-h-96 overflow-auto rounded-md bg-canvas p-3 text-ink">{{ entry.details }}</pre>
                            <p v-if="entry.truncated" class="mt-2 font-sans text-muted">{{ t('logs_truncated') }}</p>
                        </div>
                    </li>
                </ol>

                <div v-if="next !== null && !entriesError" class="border-t border-line-soft px-4 py-3 sm:px-5">
                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2 py-1 text-sm font-medium text-accent hover:bg-accent-soft disabled:cursor-wait disabled:opacity-60"
                        :disabled="isLoadingEntries"
                        :aria-busy="isLoadingEntries"
                        @click="loadEntries(next)"
                    >
                        <LoaderCircle v-if="isLoadingEntries" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                        {{ t('logs_load_more') }}
                    </button>
                </div>
            </section>
        </template>

        <ConfirmDialog
            :open="isConfirmingDelete"
            :title="t('logs_delete_title', { file: selectedName })"
            :confirm-label="t('logs_delete')"
            :busy="isDeleting"
            @confirm="deleteFile"
            @cancel="isConfirmingDelete = false"
        >
            {{ t('logs_delete_body') }}
        </ConfirmDialog>
    </div>
</template>
