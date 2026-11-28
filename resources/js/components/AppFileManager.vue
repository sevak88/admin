<script setup lang="ts">
import { ClipboardPaste, Copy, File as FileIcon, Folder, FolderPlus, House, LoaderCircle, Scissors, Search, Trash2, Upload, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppButton from '@/components/AppButton.vue';
import AppCheckbox from '@/components/AppCheckbox.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { inputClasses } from '@/fields/styles';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { formatFileSize } from '@/lib/numbers';
import type { LibraryItem, StoredFile } from '@/types';

interface UploadState {
    id: number;
    name: string;
    progress: number;
    error: string | null;
}

const props = defineProps<{
    open: boolean;
    uriKey: string;
    attribute: string;
    title: string;
    recordId?: string | number | null;
    accept?: string;
    initialDirectory?: string;
}>();

const emit = defineEmits<{ close: []; pick: [file: StoredFile] }>();

const IMAGE_EXTENSIONS = ['avif', 'bmp', 'gif', 'jpeg', 'jpg', 'png', 'webp'];

const dialog = ref<HTMLDialogElement>();
const scrollArea = ref<HTMLElement>();
const sentinel = ref<HTMLElement>();
const folderInput = ref<HTMLInputElement>();

const root = ref('');
const directory = ref('');
const items = ref<LibraryItem[]>([]);
const hasMore = ref(false);
const canManage = ref(false);
const isLoading = ref(false);
const errorMessage = ref<string | null>(null);
const search = ref('');
const selected = ref<string[]>([]);
const lastSelected = ref<string | null>(null);
const clipboard = ref<{ mode: 'move' | 'copy'; paths: string[] } | null>(null);
const uploads = ref<UploadState[]>([]);
const newFolderName = ref<string | null>(null);
const isConfirmingDelete = ref(false);
const isBusy = ref(false);
const dragDepth = ref(0);
const isDragging = computed(() => dragDepth.value > 0);

let page = 1;
let latestRequest = 0;
let uploadCounter = 0;
let searchTimer: number | undefined;
let observer: IntersectionObserver | undefined;

const breadcrumbs = computed(() => {
    const relative = root.value === '' ? directory.value : directory.value.slice(root.value.length).replace(/^\//, '');
    const segments = relative === '' ? [] : relative.split('/');

    return segments.map((name, index) => ({
        name,
        path: [root.value, ...segments.slice(0, index + 1)].filter((part) => part !== '').join('/'),
    }));
});

const selectedItems = computed(() => items.value.filter((item) => selected.value.includes(item.path)));
const pickableFile = computed(() => {
    const [only] = selectedItems.value;

    return selectedItems.value.length === 1 && only.type === 'file' && only.pickable ? only : null;
});
const isUploading = computed(() => uploads.value.some((upload) => upload.error === null));

function formatSize(size: number | null): string {
    return size === null ? '' : formatFileSize(size);
}

function isImage(item: LibraryItem): boolean {
    return item.type === 'file' && IMAGE_EXTENSIONS.includes(item.name.split('.').pop()?.toLowerCase() ?? '');
}

function messageFrom(error: unknown): string {
    const apiError = error as ApiError;
    const [firstErrors] = Object.values(apiError.errors ?? {});

    return firstErrors?.[0] ?? apiError.message;
}

/**
 * Only the latest request applies, so a slow response cannot replace a newer folder or search.
 */
async function load(reset: boolean): Promise<void> {
    const requestNumber = ++latestRequest;

    if (reset) {
        page = 1;
    }

    isLoading.value = true;

    try {
        const result = await api.libraryPage(props.uriKey, props.attribute, {
            directory: directory.value,
            search: search.value,
            page,
            recordId: props.recordId,
        });

        if (requestNumber !== latestRequest) {
            return;
        }

        root.value = result.root;
        directory.value = result.directory;
        items.value = reset ? result.items : [...items.value, ...result.items];
        hasMore.value = result.hasMore;
        canManage.value = result.canManage;
        errorMessage.value = null;
        page += 1;
    } catch (error) {
        if (requestNumber === latestRequest) {
            errorMessage.value = messageFrom(error);
            hasMore.value = false;

            if (reset && directory.value !== root.value) {
                directory.value = root.value;
            }
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

function openDirectory(path: string): void {
    directory.value = path;
    search.value = '';
    selected.value = [];
    newFolderName.value = null;
    scrollArea.value?.scrollTo({ top: 0 });
    void load(true);
}

function toggle(item: LibraryItem): void {
    selected.value = selected.value.includes(item.path)
        ? selected.value.filter((path) => path !== item.path)
        : [...selected.value, item.path];
    lastSelected.value = item.path;
}

/**
 * Click selects one item, Ctrl or Cmd adds to the selection, and Shift selects a range.
 */
function activate(item: LibraryItem, event: MouseEvent | KeyboardEvent): void {
    if (item.type === 'directory' && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        openDirectory(item.path);

        return;
    }

    if (event.ctrlKey || event.metaKey) {
        toggle(item);

        return;
    }

    if (event.shiftKey && lastSelected.value) {
        const paths = items.value.map((entry) => entry.path);
        const [start, end] = [paths.indexOf(lastSelected.value), paths.indexOf(item.path)].sort((first, second) => first - second);

        if (start >= 0) {
            selected.value = paths.slice(start, end + 1);

            return;
        }
    }

    selected.value = [item.path];
    lastSelected.value = item.path;
}

function pick(item: LibraryItem | null = pickableFile.value): void {
    if (!item || item.type !== 'file' || !item.pickable || item.url === null) {
        return;
    }

    emit('pick', { path: item.path, name: item.name, url: item.url });
}

async function uploadFiles(files: FileList | File[]): Promise<void> {
    const queued = Array.from(files).map((file) => ({ file, state: { id: ++uploadCounter, name: file.name, progress: 0, error: null } as UploadState }));
    const target = directory.value;
    let lastUploaded: LibraryItem | null = null;

    uploads.value = [...uploads.value.filter((upload) => upload.error === null), ...queued.map(({ state }) => state)];

    for (const { file, state } of queued) {
        try {
            lastUploaded = await api.uploadToLibrary(props.uriKey, props.attribute, file, target, props.recordId, (fraction) => {
                uploads.value = uploads.value.map((upload) => (upload.id === state.id ? { ...upload, progress: fraction } : upload));
            });
            uploads.value = uploads.value.filter((upload) => upload.id !== state.id);
        } catch (error) {
            uploads.value = uploads.value.map((upload) => (upload.id === state.id ? { ...upload, error: messageFrom(error) } : upload));
        }
    }

    if (directory.value === target) {
        await load(true);

        if (lastUploaded && queued.length === 1) {
            selected.value = [lastUploaded.path];
        }
    }
}

function onFileInput(event: Event): void {
    const input = event.target as HTMLInputElement;

    if (input.files?.length) {
        void uploadFiles(input.files);
    }

    input.value = '';
}

const isFileDrag = (event: DragEvent): boolean => event.dataTransfer?.types.includes('Files') ?? false;

/**
 * Count enter and leave events, because moving over a child fires leave on the parent.
 */
function onDragEnter(event: DragEvent): void {
    if (isFileDrag(event)) {
        dragDepth.value += 1;
    }
}

function onDragLeave(event: DragEvent): void {
    if (isFileDrag(event)) {
        dragDepth.value = Math.max(0, dragDepth.value - 1);
    }
}

function onDrop(event: DragEvent): void {
    dragDepth.value = 0;

    if (event.dataTransfer?.files.length) {
        void uploadFiles(event.dataTransfer.files);
    }
}

async function startNewFolder(): Promise<void> {
    newFolderName.value = '';
    await nextTick();
    folderInput.value?.focus();
}

async function createFolder(): Promise<void> {
    if (!newFolderName.value?.trim()) {
        return;
    }

    isBusy.value = true;

    try {
        await api.createLibraryFolder(props.uriKey, props.attribute, directory.value, newFolderName.value, props.recordId);
        newFolderName.value = null;
        await load(true);
    } catch (error) {
        errorMessage.value = messageFrom(error);
    } finally {
        isBusy.value = false;
    }
}

function startTransfer(mode: 'move' | 'copy'): void {
    clipboard.value = { mode, paths: [...selected.value] };
    selected.value = [];
}

async function paste(): Promise<void> {
    if (!clipboard.value) {
        return;
    }

    isBusy.value = true;

    try {
        await api.transferLibraryItems(props.uriKey, props.attribute, clipboard.value.mode, clipboard.value.paths, directory.value, props.recordId);
        clipboard.value = null;
        await load(true);
    } catch (error) {
        errorMessage.value = messageFrom(error);
    } finally {
        isBusy.value = false;
    }
}

async function deleteSelected(): Promise<void> {
    isBusy.value = true;

    try {
        await api.deleteLibraryItems(props.uriKey, props.attribute, selected.value, props.recordId);
        selected.value = [];
        isConfirmingDelete.value = false;
        await load(true);
    } catch (error) {
        isConfirmingDelete.value = false;
        errorMessage.value = messageFrom(error);
    } finally {
        isBusy.value = false;
    }
}

function close(): void {
    emit('close');
}

watch(search, () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        selected.value = [];
        void load(true);
    }, 250);
});

watch(
    () => props.open,
    async (isOpen) => {
        if (!isOpen) {
            observer?.disconnect();
            dialog.value?.close();

            return;
        }

        directory.value = props.initialDirectory ?? '';
        search.value = '';
        selected.value = [];
        items.value = [];
        errorMessage.value = null;
        dialog.value?.showModal();

        await load(true);
        await nextTick();

        observer = new IntersectionObserver(
            ([entry]) => {
                if (entry?.isIntersecting && hasMore.value && !isLoading.value) {
                    void load(false);
                }
            },
            { root: scrollArea.value, rootMargin: '200px' },
        );

        if (sentinel.value) {
            observer.observe(sentinel.value);
        }
    },
);

onBeforeUnmount(() => {
    observer?.disconnect();
    window.clearTimeout(searchTimer);
});
</script>

<template>
    <dialog
        ref="dialog"
        class="m-0 h-dvh max-h-none w-full max-w-none bg-surface p-0 text-ink shadow-overlay sm:m-auto sm:h-[85vh] sm:max-w-4xl sm:rounded-lg sm:border sm:border-line"
        :aria-label="t('file_library')"
        @cancel.prevent="close"
    >
        <div
            class="relative flex h-full flex-col"
            @dragenter.prevent="onDragEnter"
            @dragover.prevent
            @dragleave="onDragLeave"
            @drop.prevent="onDrop"
        >
            <header class="flex items-center gap-3 border-b border-line px-4 py-3">
                <h2 class="min-w-0 flex-1 truncate text-base font-semibold">{{ title }}</h2>
                <button type="button" class="rounded-md p-1.5 text-muted hover:bg-raised hover:text-ink" :aria-label="t('close')" @click="close">
                    <X class="size-5" aria-hidden="true" />
                </button>
            </header>

            <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2">
                <nav :aria-label="t('folder_path')" class="min-w-0 flex-1">
                    <ol class="flex flex-wrap items-center gap-1 text-sm">
                        <li>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded px-1.5 py-1 hover:bg-raised"
                                :aria-current="breadcrumbs.length === 0 ? 'location' : undefined"
                                @click="openDirectory(root)"
                            >
                                <House class="size-4" aria-hidden="true" />
                                {{ t('library_root') }}
                            </button>
                        </li>
                        <li v-for="(crumb, index) in breadcrumbs" :key="crumb.path" class="flex items-center gap-1">
                            <span class="text-muted" aria-hidden="true">/</span>
                            <button
                                type="button"
                                class="max-w-40 truncate rounded px-1.5 py-1 hover:bg-raised"
                                :aria-current="index === breadcrumbs.length - 1 ? 'location' : undefined"
                                @click="openDirectory(crumb.path)"
                            >
                                {{ crumb.name }}
                            </button>
                        </li>
                    </ol>
                </nav>
                <label class="relative w-full sm:w-56">
                    <span class="sr-only">{{ t('search_files') }}</span>
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
                    <input v-model="search" type="search" :placeholder="t('search_files')" :class="inputClasses" class="pl-8" />
                </label>
                <label
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-accent bg-accent px-3 py-1.5 text-sm font-medium text-accent-ink shadow-control hover:opacity-90 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent"
                >
                    <Upload class="size-4" aria-hidden="true" />
                    {{ t('upload_files') }}
                    <input type="file" multiple class="sr-only" :accept="accept" @change="onFileInput" />
                </label>
                <AppButton v-if="canManage" @click="startNewFolder">
                    <FolderPlus class="size-4" aria-hidden="true" />
                    {{ t('new_folder') }}
                </AppButton>
            </div>

            <div v-if="selected.length > 0 && canManage" class="flex flex-wrap items-center gap-2 border-b border-line bg-accent-soft px-4 py-2 text-sm">
                <span class="font-medium">{{ t('selected_count', { count: selected.length }) }}</span>
                <span class="flex-1" />
                <AppButton @click="startTransfer('move')">
                    <Scissors class="size-4" aria-hidden="true" />
                    {{ t('move') }}
                </AppButton>
                <AppButton @click="startTransfer('copy')">
                    <Copy class="size-4" aria-hidden="true" />
                    {{ t('copy') }}
                </AppButton>
                <AppButton variant="danger" @click="isConfirmingDelete = true">
                    <Trash2 class="size-4" aria-hidden="true" />
                    {{ t('delete') }}
                </AppButton>
                <AppButton @click="selected = []">{{ t('clear_selection') }}</AppButton>
            </div>

            <div v-if="clipboard" class="flex flex-wrap items-center gap-2 border-b border-line bg-raised px-4 py-2 text-sm" role="status">
                <span class="min-w-0 flex-1">
                    {{ t(clipboard.mode === 'move' ? 'clipboard_move' : 'clipboard_copy', { count: clipboard.paths.length }) }}
                </span>
                <AppButton variant="primary" :disabled="isBusy" @click="paste">
                    <ClipboardPaste class="size-4" aria-hidden="true" />
                    {{ t(clipboard.mode === 'move' ? 'move_here' : 'copy_here') }}
                </AppButton>
                <AppButton @click="clipboard = null">{{ t('cancel') }}</AppButton>
            </div>

            <form v-if="newFolderName !== null" class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2" @submit.prevent="createFolder">
                <label class="min-w-0 flex-1">
                    <span class="sr-only">{{ t('folder_name') }}</span>
                    <input ref="folderInput" v-model="newFolderName" type="text" maxlength="100" :placeholder="t('folder_name')" :class="inputClasses" />
                </label>
                <AppButton variant="primary" type="submit" :disabled="isBusy">{{ t('create_folder') }}</AppButton>
                <AppButton @click="newFolderName = null">{{ t('cancel') }}</AppButton>
            </form>

            <div v-if="errorMessage" class="border-b border-line bg-danger-soft px-4 py-2 text-sm text-danger" role="alert">{{ errorMessage }}</div>

            <ul v-if="uploads.length > 0" class="space-y-1 border-b border-line px-4 py-2 text-sm">
                <li v-for="upload in uploads" :key="upload.id">
                    <template v-if="upload.error === null">
                        <span class="text-muted" role="status">{{ t('upload_progress', { name: upload.name, percent: Math.round(upload.progress * 100) }) }}</span>
                        <span class="mt-1 block h-1 overflow-hidden rounded bg-raised" aria-hidden="true">
                            <span class="block h-full bg-accent transition-[width]" :style="{ width: `${Math.round(upload.progress * 100)}%` }" />
                        </span>
                    </template>
                    <span v-else class="text-danger" role="alert">{{ t('upload_failed', { name: upload.name, message: upload.error }) }}</span>
                </li>
            </ul>

            <div ref="scrollArea" class="min-h-0 flex-1 overflow-y-auto p-4">
                <ul v-if="items.length > 0" class="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-5" :aria-busy="isLoading || undefined">
                    <li
                        v-for="item in items"
                        :key="item.path"
                        class="group relative rounded-lg border bg-surface"
                        :class="selected.includes(item.path) ? 'border-accent ring-2 ring-accent' : 'border-line hover:border-muted'"
                    >
                        <AppCheckbox
                            v-if="canManage"
                            class="absolute top-2 left-2 z-10"
                            :model-value="selected.includes(item.path)"
                            :aria-label="t('select_item', { name: item.name })"
                            @update:model-value="toggle(item)"
                        />
                        <button
                            type="button"
                            class="flex w-full flex-col items-stretch gap-1 rounded-lg p-2 text-left"
                            :class="{ 'opacity-50': item.type === 'file' && !item.pickable }"
                            :title="item.type === 'file' && !item.pickable ? t('not_pickable') : item.name"
                            @click="activate(item, $event)"
                            @dblclick="pick(item)"
                            @keydown.enter.prevent="item.type === 'file' && item.pickable ? pick(item) : activate(item, $event)"
                        >
                            <span class="flex aspect-square items-center justify-center overflow-hidden rounded bg-raised">
                                <img v-if="isImage(item) && item.url" :src="item.url" alt="" loading="lazy" class="size-full object-cover" />
                                <Folder v-else-if="item.type === 'directory'" class="size-10 text-accent" aria-hidden="true" />
                                <FileIcon v-else class="size-10 text-muted" aria-hidden="true" />
                            </span>
                            <span class="truncate text-sm font-medium">{{ item.name }}</span>
                            <span v-if="item.type === 'file'" class="text-xs text-muted">{{ formatSize(item.size) }}</span>
                        </button>
                    </li>
                </ul>
                <p v-else-if="!isLoading" class="py-12 text-center text-sm text-muted">
                    {{ search ? t('no_file_matches') : t('empty_folder') }}
                </p>
                <div ref="sentinel" class="h-px" aria-hidden="true" />
                <p v-if="isLoading" class="flex items-center justify-center gap-2 py-4 text-sm text-muted">
                    <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
                    {{ t('loading_more') }}
                </p>
            </div>

            <footer class="flex items-center gap-2 border-t border-line px-4 py-3">
                <span class="min-w-0 flex-1 truncate text-sm text-muted">{{ pickableFile?.name ?? '' }}</span>
                <AppButton @click="close">{{ t('cancel') }}</AppButton>
                <AppButton variant="primary" :disabled="pickableFile === null || isUploading" @click="pick()">{{ t('choose') }}</AppButton>
            </footer>

            <div
                v-if="isDragging"
                class="pointer-events-none absolute inset-0 flex items-center justify-center rounded-lg border-2 border-dashed border-accent bg-accent-soft/90 text-sm font-medium text-ink"
            >
                {{ t('drop_files') }}
            </div>
        </div>

        <ConfirmDialog
            :open="isConfirmingDelete"
            :title="t('delete_files_heading', { count: selected.length })"
            :confirm-label="t('delete')"
            :busy="isBusy"
            @confirm="deleteSelected"
            @cancel="isConfirmingDelete = false"
        >
            {{ t('delete_files_body') }}
        </ConfirmDialog>
    </dialog>
</template>
