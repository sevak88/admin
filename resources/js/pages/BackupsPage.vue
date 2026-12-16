<script setup lang="ts">
import { Archive, CircleAlert, Download, LoaderCircle, Trash2, TriangleAlert } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppButton from '@/components/AppButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { formatFileSize } from '@/lib/numbers';
import { showNotice } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import type { Backup, BackupContents, BackupListing } from '@/types';

/**
 * The backups screen from admin.backups: the backups spatie/laravel-backup keeps on its disks, newest first,
 * with download and delete, and a button that starts a new one on the queue. While one runs, the list is asked again every few seconds.
 */
const isAvailable = (window.AdminConfig.backups ?? null) !== null;

/** How often the list is asked again while a backup runs, in milliseconds. */
const POLL_INTERVAL = 5000;

const listing = ref<BackupListing | null>(null);
const isLoading = ref(true);
const loadError = ref<string | null>(null);

const isChoosing = ref(false);
const contents = ref<BackupContents>('full');
const isStarting = ref(false);

const downloading = ref<string | null>(null);
const pendingDelete = ref<Backup | null>(null);
const isDeleting = ref(false);

let pollTimer: number | undefined;

const contentOptions: BackupContents[] = ['full', 'database', 'files'];

const locale = document.documentElement.lang || undefined;
const dateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });
const timeFormat = new Intl.DateTimeFormat(locale, { timeStyle: 'short' });

const backups = computed(() => listing.value?.data ?? []);
const running = computed(() => listing.value?.running ?? null);
const failure = computed(() => (running.value === null ? (listing.value?.failure ?? null) : null));
const unreachableDisks = computed(() => (listing.value?.disks ?? []).filter((disk) => !disk.reachable).map((disk) => disk.name));
const showsDisk = computed(() => (listing.value?.disks.length ?? 0) > 1);
const canCreate = computed(() => listing.value?.abilities.create ?? false);
const canDelete = computed(() => listing.value?.abilities.delete ?? false);

const keyOf = (backup: Backup): string => `${backup.disk}/${backup.name}`;
const contentsLabel = (value: BackupContents): string => t(`backups_contents_${value}`);

const runningText = computed(() => {
    if (running.value === null) {
        return '';
    }

    const replacements = { contents: contentsLabel(running.value.contents), time: timeFormat.format(new Date(running.value.started_at)) };

    return running.value.started_by === '' ? t('backups_running_anonymous', replacements) : t('backups_running', { ...replacements, user: running.value.started_by });
});

/**
 * Ask for the list again in a few seconds while a backup runs, and say how it ended once it stops.
 */
function schedulePoll(): void {
    window.clearTimeout(pollTimer);

    if (running.value === null) {
        return;
    }

    pollTimer = window.setTimeout(async () => {
        await load();

        if (running.value === null) {
            if (listing.value?.failure) {
                showNotice(t('backups_failed', { contents: contentsLabel(listing.value.failure.contents), time: timeFormat.format(new Date(listing.value.failure.failed_at)) }), 'error');
            } else {
                showNotice(t('backups_finished'));
            }
        }
    }, POLL_INTERVAL);
}

async function load(): Promise<void> {
    loadError.value = null;

    try {
        listing.value = await api.backups();
    } catch (error) {
        loadError.value = (error as ApiError).message;
    } finally {
        isLoading.value = false;
    }

    schedulePoll();
}

async function start(): Promise<void> {
    isStarting.value = true;

    try {
        await api.createBackup(contents.value);
        isChoosing.value = false;
        showNotice(t('backups_started'));
    } catch (error) {
        isChoosing.value = false;
        showNotice((error as ApiError).message, 'error');
    } finally {
        isStarting.value = false;
    }

    // With the sync queue the backup is already done, so the list shows it at once.
    await load();
}

async function download(backup: Backup): Promise<void> {
    downloading.value = keyOf(backup);

    try {
        await api.downloadBackup(backup);
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        downloading.value = null;
    }
}

async function deleteBackup(): Promise<void> {
    const backup = pendingDelete.value;

    if (backup === null) {
        return;
    }

    isDeleting.value = true;

    try {
        await api.deleteBackup(backup);
        showNotice(t('backups_deleted', { file: backup.name }));
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        pendingDelete.value = null;
        isDeleting.value = false;
    }

    await load();
}

onMounted(() => {
    if (isAvailable) {
        void load();
    }
});

onBeforeUnmount(() => window.clearTimeout(pollTimer));
</script>

<template>
    <NotFoundPage v-if="!isAvailable" />
    <div v-else class="max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">{{ t('backups') }}</h1>
            <AppButton v-if="canCreate" variant="primary" :disabled="running !== null" @click="isChoosing = true">
                <Archive class="size-4" aria-hidden="true" />
                {{ t('backups_create') }}
            </AppButton>
        </div>

        <p v-if="loadError" role="alert" class="mt-4 text-sm text-danger">{{ loadError }}</p>
        <p v-else-if="isLoading" class="mt-4 text-sm text-muted" role="status">{{ t('backups_loading') }}</p>

        <template v-else>
            <p v-if="running" class="mt-5 flex items-center gap-2.5 rounded-lg bg-accent-soft px-4 py-3 text-sm text-ink" role="status" data-backup-running>
                <LoaderCircle class="size-4 flex-none animate-spin text-accent motion-reduce:animate-none" aria-hidden="true" />
                {{ runningText }}
            </p>
            <p v-else-if="failure" class="mt-5 flex items-start gap-2.5 rounded-lg bg-danger-soft px-4 py-3 text-sm text-ink" role="alert" data-backup-failure>
                <CircleAlert class="mt-0.5 size-4 flex-none text-danger" aria-hidden="true" />
                {{ t('backups_failed', { contents: contentsLabel(failure.contents), time: dateFormat.format(new Date(failure.failed_at)) }) }}
            </p>
            <p v-for="disk in unreachableDisks" :key="disk" class="mt-3 flex items-start gap-2.5 rounded-lg bg-warning-soft px-4 py-3 text-sm text-ink" role="alert">
                <TriangleAlert class="mt-0.5 size-4 flex-none text-warning" aria-hidden="true" />
                {{ t('backups_disk_unreachable', { disk }) }}
            </p>

            <div v-if="backups.length === 0" class="mt-5 rounded-lg bg-surface px-5 py-4 text-sm text-muted shadow-card">{{ t('backups_none') }}</div>

            <section v-else class="mt-5 overflow-hidden rounded-lg bg-surface shadow-card" :aria-label="t('backups')">
                <table class="w-full text-sm">
                    <thead class="border-b border-line-soft text-left text-xs font-medium text-muted max-sm:sr-only">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 font-medium">{{ t('backups_date') }}</th>
                            <th v-if="showsDisk" scope="col" class="px-3 py-2.5 font-medium">{{ t('backups_disk') }}</th>
                            <th scope="col" class="px-3 py-2.5 text-right font-medium">{{ t('backups_size') }}</th>
                            <th scope="col" class="px-5 py-2.5"><span class="sr-only">{{ t('actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line-soft">
                        <tr v-for="backup in backups" :key="keyOf(backup)" class="max-sm:flex max-sm:flex-wrap max-sm:items-center max-sm:gap-x-3 max-sm:px-4 max-sm:py-3" data-backup>
                            <td class="sm:px-5 sm:py-3 max-sm:w-full">
                                <time class="font-medium text-ink" :datetime="backup.date">{{ dateFormat.format(new Date(backup.date)) }}</time>
                                <span class="block truncate text-xs text-muted">{{ backup.name }}</span>
                            </td>
                            <td v-if="showsDisk" class="text-muted sm:px-3 sm:py-3">{{ backup.disk }}</td>
                            <td class="text-muted tabular-nums sm:px-3 sm:py-3 sm:text-right">{{ formatFileSize(backup.size) }}</td>
                            <td class="sm:px-5 sm:py-3 max-sm:ml-auto">
                                <div class="flex justify-end gap-2">
                                    <AppButton
                                        :disabled="downloading === keyOf(backup)"
                                        :aria-label="`${t('backups_download')}: ${backup.name}`"
                                        :title="t('backups_download')"
                                        @click="download(backup)"
                                    >
                                        <Download class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': downloading === keyOf(backup) }" aria-hidden="true" />
                                        <span class="max-md:hidden">{{ t('backups_download') }}</span>
                                    </AppButton>
                                    <AppButton
                                        v-if="canDelete"
                                        variant="danger"
                                        :aria-label="`${t('backups_delete')}: ${backup.name}`"
                                        :title="t('backups_delete')"
                                        @click="pendingDelete = backup"
                                    >
                                        <Trash2 class="size-4" aria-hidden="true" />
                                    </AppButton>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </template>

        <ConfirmDialog
            :open="isChoosing"
            :title="t('backups_create_title')"
            :confirm-label="t('backups_start')"
            :busy="isStarting"
            tone="neutral"
            @confirm="start"
            @cancel="isChoosing = false"
        >
            <p>{{ t('backups_create_body') }}</p>
            <fieldset class="mt-4 space-y-2">
                <legend class="mb-2 text-xs font-medium text-muted">{{ t('backups_contents') }}</legend>
                <label v-for="option in contentOptions" :key="option" class="flex cursor-pointer items-center gap-2 text-sm text-ink">
                    <input v-model="contents" type="radio" name="admin-backup-contents" :value="option" class="size-4 flex-none accent-accent" />
                    {{ contentsLabel(option) }}
                </label>
            </fieldset>
        </ConfirmDialog>

        <ConfirmDialog
            :open="pendingDelete !== null"
            :title="t('backups_delete_title', { file: pendingDelete?.name ?? '' })"
            :confirm-label="t('backups_delete')"
            :busy="isDeleting"
            @confirm="deleteBackup"
            @cancel="pendingDelete = null"
        >
            {{ t('backups_delete_body', { disk: pendingDelete?.disk ?? '' }) }}
        </ConfirmDialog>
    </div>
</template>
