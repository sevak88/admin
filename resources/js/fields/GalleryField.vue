<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

/**
 * A list of uploaded images, or files with `meta.image` false. Each file uploads on its own as soon as it is
 * chosen, and the form saves the whole list in order: stored files as they came from the API, new ones as
 * {token, name}. Icons are inline SVG, because field components cannot import an icon library.
 */
interface GalleryItem {
    path?: string;
    token?: string;
    name: string;
    url?: string;
    alt?: string | null;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: GalleryItem[] | null] }>();
const route = useRoute();

const isImageGallery = computed(() => props.field.meta.image !== false);
const hasAltText = computed(() => props.field.meta.alt_text === true);
const maxFiles = computed(() => (props.field.meta.max_files as number | null | undefined) ?? null);
const accept = computed(() => (typeof props.field.meta.accept === 'string' ? props.field.meta.accept : undefined));
const baseId = computed(() => props.inputId ?? `gallery-${props.field.attribute}`);

/** A working copy, so uploads finishing close together cannot overwrite each other. */
const items = ref<GalleryItem[]>([]);

watch(
    () => props.modelValue,
    (value) => {
        items.value = Array.isArray(value) ? (value as GalleryItem[]) : [];
    },
    { immediate: true },
);

const roomLeft = computed(() => (maxFiles.value === null ? Infinity : Math.max(maxFiles.value - items.value.length, 0)));
const uploading = ref<{ name: string; current: number; total: number } | null>(null);
const uploadErrors = ref<string[]>([]);
const announcement = ref('');
const isDragging = ref(false);
let dragDepth = 0;

/** Previews of new uploads, by token, until the form saves them. */
const previews = ref<Record<string, string>>({});

const itemKey = (item: GalleryItem): string => item.path ?? item.token ?? item.name;
const imageUrl = (item: GalleryItem): string | undefined => item.url ?? (item.token ? previews.value[item.token] : undefined);

function emitItems(nextItems: GalleryItem[]): void {
    items.value = nextItems;
    emit('update:modelValue', nextItems.length === 0 ? null : nextItems);
}

/**
 * Upload one file at a time, so items keep the order they were chosen in. Files beyond the limit are skipped.
 */
async function uploadFiles(files: File[]): Promise<void> {
    uploadErrors.value = [];

    const accepted = files.slice(0, roomLeft.value);
    const skipped = files.length - accepted.length;
    const recordId = route.params.id ? String(route.params.id) : null;
    let addedCount = 0;

    for (const [index, file] of accepted.entries()) {
        uploading.value = { name: file.name, current: index + 1, total: accepted.length };

        try {
            const result = await api.uploadFile(String(route.params.resource), props.field.attribute, file, recordId);

            if (isImageGallery.value) {
                previews.value = { ...previews.value, [result.token]: URL.createObjectURL(file) };
            }

            emitItems([...items.value, { token: result.token, name: result.name, ...(hasAltText.value ? { alt: null } : {}) }]);
            addedCount++;
        } catch (error) {
            const failure = error as { message: string; errors?: Record<string, string[]> };

            uploadErrors.value.push(t('upload_failed', { name: file.name, message: failure.errors?.file?.[0] ?? failure.message }));
        }
    }

    uploading.value = null;

    if (skipped > 0) {
        uploadErrors.value.push(t('gallery_too_many', { count: skipped }));
    }

    announcement.value = t('gallery_added', { count: addedCount });
}

function onFileInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    input.value = '';
    void uploadFiles(files);
}

/** Enter and leave fire for every child, so a counter tells when the pointer really leaves the box. */
function onDragEnter(): void {
    dragDepth++;
    isDragging.value = true;
}

function onDragLeave(): void {
    dragDepth = Math.max(dragDepth - 1, 0);
    isDragging.value = dragDepth > 0;
}

function onDrop(event: DragEvent): void {
    dragDepth = 0;
    isDragging.value = false;

    if (!props.field.readonly && uploading.value === null) {
        void uploadFiles(Array.from(event.dataTransfer?.files ?? []));
    }
}

async function moveItem(index: number, offset: -1 | 1): Promise<void> {
    const target = index + offset;

    if (target < 0 || target >= items.value.length) {
        return;
    }

    const nextItems = [...items.value];

    [nextItems[index], nextItems[target]] = [nextItems[target], nextItems[index]];
    emitItems(nextItems);
    announcement.value = t('gallery_moved', { name: nextItems[target].name, position: target + 1 });

    await nextTick();

    const isAtEnd = offset === -1 ? target === 0 : target === nextItems.length - 1;
    const direction = isAtEnd ? (offset === -1 ? 'later' : 'earlier') : offset === -1 ? 'earlier' : 'later';

    document.getElementById(`${baseId.value}.${target}.${direction}`)?.focus();
}

async function removeItem(index: number): Promise<void> {
    const [removed] = items.value.slice(index, index + 1);

    if (removed.token && previews.value[removed.token]) {
        URL.revokeObjectURL(previews.value[removed.token]);
    }

    emitItems(items.value.filter((_, itemIndex) => itemIndex !== index));
    announcement.value = t('gallery_removed', { name: removed.name });

    await nextTick();

    const next = Math.min(index, items.value.length - 1);

    document.getElementById(next >= 0 ? `${baseId.value}.${next}.remove` : baseId.value)?.focus();
}

function setAlt(index: number, alt: string): void {
    emitItems(items.value.map((item, itemIndex) => (itemIndex === index ? { ...item, alt } : item)));
}

/** Errors on an item, such as an alt text that is too long, keyed `0.alt` below the field. */
const itemError = (index: number, key: string): string | undefined => props.errors?.[`${index}.${key}`]?.[0];

onBeforeUnmount(() => Object.values(previews.value).forEach((url) => URL.revokeObjectURL(url)));

const iconButtonClasses =
    'inline-flex rounded-md bg-surface/90 p-1 text-muted shadow-control ring-1 ring-line hover:text-ink disabled:cursor-not-allowed disabled:opacity-40';
</script>

<template>
    <div
        v-if="mode === 'form'"
        class="space-y-3 rounded-md"
        :class="{ 'outline-2 outline-offset-4 outline-accent outline-dashed': isDragging }"
        data-gallery
        @dragenter.prevent="onDragEnter"
        @dragleave="onDragLeave"
        @dragover.prevent
        @drop.prevent="onDrop"
    >
        <p v-if="items.length === 0" class="rounded-md border border-dashed border-line px-4 py-6 text-center text-sm text-muted">
            {{ t(field.readonly ? 'empty' : 'gallery_empty') }}
        </p>

        <ol v-else class="grid gap-3" :class="isImageGallery ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4' : 'grid-cols-1'">
            <li
                v-for="(item, index) in items"
                :key="itemKey(item)"
                class="overflow-hidden rounded-md border border-line bg-raised"
                :class="{ 'border-danger': errors?.[String(index)] }"
                :data-gallery-item="index"
            >
                <div :class="isImageGallery ? 'relative' : 'flex items-center gap-3 p-2'">
                    <img
                        v-if="isImageGallery && imageUrl(item)"
                        :src="imageUrl(item)"
                        :alt="item.alt || t('preview_of', { name: item.name })"
                        class="aspect-square w-full bg-surface object-cover"
                        loading="lazy"
                    />
                    <span v-if="!isImageGallery" class="min-w-0 flex-1 truncate text-sm font-medium">
                        <a v-if="item.url" :href="item.url" :download="item.name" class="text-accent hover:underline">{{ item.name }}</a>
                        <template v-else>{{ item.name }}</template>
                    </span>
                    <span v-if="item.token" class="text-xs text-muted" :class="isImageGallery ? 'absolute bottom-1.5 left-1.5 rounded bg-surface/90 px-1.5 py-0.5' : ''">
                        {{ t('gallery_new') }}
                    </span>
                    <div v-if="!field.readonly" class="flex gap-1" :class="isImageGallery ? 'absolute top-1.5 right-1.5' : ''">
                        <button
                            :id="`${baseId}.${index}.earlier`"
                            type="button"
                            :class="iconButtonClasses"
                            :disabled="index === 0"
                            :aria-label="t('gallery_move_earlier', { name: item.name })"
                            :title="t('gallery_move_earlier', { name: item.name })"
                            @click="moveItem(index, -1)"
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7" /><path d="M19 12H5" /></svg>
                        </button>
                        <button
                            :id="`${baseId}.${index}.later`"
                            type="button"
                            :class="iconButtonClasses"
                            :disabled="index === items.length - 1"
                            :aria-label="t('gallery_move_later', { name: item.name })"
                            :title="t('gallery_move_later', { name: item.name })"
                            @click="moveItem(index, 1)"
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14" /><path d="m12 5 7 7-7 7" /></svg>
                        </button>
                        <button
                            :id="`${baseId}.${index}.remove`"
                            type="button"
                            :class="[iconButtonClasses, 'hover:text-danger']"
                            :aria-label="t('gallery_remove', { name: item.name })"
                            :title="t('gallery_remove', { name: item.name })"
                            data-gallery-remove
                            @click="removeItem(index)"
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18" /><path d="m6 6 12 12" /></svg>
                        </button>
                    </div>
                </div>
                <div v-if="hasAltText" class="border-t border-line p-2">
                    <label :for="`${baseId}.${index}.alt`" class="sr-only">{{ t('gallery_alt_label', { name: item.name }) }}</label>
                    <input
                        :id="`${baseId}.${index}.alt`"
                        type="text"
                        :value="item.alt ?? ''"
                        :placeholder="t('gallery_alt_placeholder')"
                        :disabled="field.readonly"
                        maxlength="255"
                        :aria-invalid="Boolean(itemError(index, 'alt')) || undefined"
                        :aria-describedby="itemError(index, 'alt') ? `${baseId}.${index}.alt-error` : undefined"
                        class="w-full rounded border border-line bg-surface px-2 py-1 text-xs text-ink placeholder:text-muted aria-invalid:border-danger"
                        @input="setAlt(index, ($event.target as HTMLInputElement).value)"
                    />
                    <p v-if="itemError(index, 'alt')" :id="`${baseId}.${index}.alt-error`" class="mt-1 text-xs text-danger">{{ itemError(index, 'alt') }}</p>
                </div>
            </li>
        </ol>

        <div v-if="!field.readonly" class="flex flex-wrap items-center gap-3">
            <template v-if="roomLeft > 0">
                <input
                    :id="baseId"
                    type="file"
                    multiple
                    class="peer sr-only"
                    :accept="accept"
                    :disabled="uploading !== null"
                    :aria-invalid="invalid || undefined"
                    :aria-describedby="describedBy"
                    @change="onFileInput"
                />
                <label
                    :for="baseId"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control hover:bg-raised peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:cursor-not-allowed peer-disabled:opacity-60"
                >
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14" /><path d="M12 5v14" /></svg>
                    {{ t(isImageGallery ? 'gallery_add_images' : 'gallery_add_files') }}
                </label>
                <span class="text-sm text-muted">{{ t('gallery_drop_hint') }}</span>
            </template>
            <p v-else :id="baseId" tabindex="-1" class="text-sm text-muted">{{ t('gallery_full', { count: maxFiles ?? 0 }) }}</p>
            <span v-if="uploading" class="truncate text-sm text-muted">{{ t('gallery_uploading', { name: uploading.name, current: uploading.current, total: uploading.total }) }}</span>
        </div>

        <ul v-if="uploadErrors.length > 0" class="space-y-1 text-sm text-danger" role="alert">
            <li v-for="message in uploadErrors" :key="message">{{ message }}</li>
        </ul>
        <p class="sr-only" aria-live="polite">{{ uploading ? t('gallery_uploading', { name: uploading.name, current: uploading.current, total: uploading.total }) : announcement }}</p>
    </div>

    <span v-else-if="items.length === 0" class="text-muted">{{ t('empty') }}</span>

    <span v-else-if="mode === 'index'" class="inline-flex items-center gap-1.5">
        <img
            v-if="isImageGallery && items[0].url"
            :src="items[0].url"
            :alt="items[0].alt || t('preview_of', { name: items[0].name })"
            class="size-8 rounded border border-line bg-surface object-cover"
            loading="lazy"
        />
        <span v-if="!isImageGallery || items.length > 1" class="inline-flex rounded bg-accent-soft px-2 py-0.5 text-xs font-medium text-accent">
            {{ isImageGallery ? t('gallery_more', { count: items.length - 1 }) : t('gallery_count', { count: items.length }) }}
        </span>
    </span>

    <ul v-else-if="isImageGallery" class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
        <li v-for="item in items" :key="itemKey(item)">
            <a :href="item.url" target="_blank" rel="noopener" class="block overflow-hidden rounded-md border border-line bg-surface">
                <img :src="item.url" :alt="item.alt || t('preview_of', { name: item.name })" class="aspect-square w-full object-cover" loading="lazy" />
            </a>
            <p v-if="item.alt" class="mt-1 text-xs text-muted">{{ item.alt }}</p>
        </li>
    </ul>

    <ul v-else class="space-y-1">
        <li v-for="item in items" :key="itemKey(item)">
            <a :href="item.url" :download="item.name" class="text-accent hover:underline" :aria-label="t('download_file', { name: item.name })">{{ item.name }}</a>
        </li>
    </ul>
</template>
