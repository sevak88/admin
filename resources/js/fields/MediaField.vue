<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import { inputClasses } from '@/fields/styles';
import type { FieldProps, StoredMedia } from '@/types';

interface PendingUpload {
    token: string;
    name: string;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: StoredMedia | PendingUpload | null] }>();

const route = useRoute();
const busyText = ref<string | null>(null);
const uploadError = ref<string | null>(null);
const localPreview = ref<string | null>(null);
const remoteUrl = ref('');

const isStoredMedia = (value: unknown): value is StoredMedia =>
    typeof value === 'object' && value !== null && 'id' in value && typeof (value as StoredMedia).url === 'string';

const isPendingUpload = (value: unknown): value is PendingUpload =>
    typeof value === 'object' && value !== null && typeof (value as PendingUpload).token === 'string';

/** The file the record had when the form opened, so a removal can be undone. */
const originalMedia = isStoredMedia(props.modelValue) ? props.modelValue : null;

const storedMedia = computed(() => (isStoredMedia(props.modelValue) ? props.modelValue : null));
const pendingUpload = computed(() => (isPendingUpload(props.modelValue) ? props.modelValue : null));
const isImage = computed(() => props.field.meta.image === true);
const acceptsUrls = computed(() => props.field.meta.from_url === true);
const accept = computed(() => (typeof props.field.meta.accept === 'string' ? props.field.meta.accept : undefined));
const isRemoved = computed(() => originalMedia !== null && props.modelValue === null);
const hasFile = computed(() => storedMedia.value !== null || pendingUpload.value !== null);
const fileName = computed(() => storedMedia.value?.name ?? pendingUpload.value?.name ?? '');
const urlInputId = computed(() => `${props.inputId}-url`);

/** A stored image shows its preview conversion, and a new upload its local copy, or nothing for a download. */
const previewUrl = computed(() => (pendingUpload.value ? localPreview.value : (storedMedia.value?.preview_url ?? null)));

const recordId = (): string | null => props.recordId ?? (route.params.id ? String(route.params.id) : null);

function setLocalPreview(file: File | null): void {
    if (localPreview.value) {
        URL.revokeObjectURL(localPreview.value);
    }

    localPreview.value = file && isImage.value ? URL.createObjectURL(file) : null;
}

function failureMessage(error: unknown, key: string): string {
    const failure = error as { message: string; errors?: Record<string, string[]> };

    return failure.errors?.[key]?.[0] ?? failure.message;
}

async function upload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    input.value = '';

    if (!file) {
        return;
    }

    uploadError.value = null;
    busyText.value = t('uploading_file', { name: file.name });

    try {
        const result = await api.uploadFile(String(route.params.resource), props.field.attribute, file, recordId());

        setLocalPreview(file);
        emit('update:modelValue', { token: result.token, name: result.name });
    } catch (error) {
        uploadError.value = failureMessage(error, 'file');
    } finally {
        busyText.value = null;
    }
}

async function download(): Promise<void> {
    const url = remoteUrl.value.trim();

    if (url === '') {
        return;
    }

    uploadError.value = null;
    busyText.value = t('media_downloading', { url });

    try {
        const result = await api.uploadFromUrl(String(route.params.resource), props.field.attribute, url, recordId());

        setLocalPreview(null);
        remoteUrl.value = '';
        emit('update:modelValue', { token: result.token, name: result.name });
    } catch (error) {
        uploadError.value = failureMessage(error, 'url');
    } finally {
        busyText.value = null;
    }
}

function remove(): void {
    setLocalPreview(null);
    uploadError.value = null;
    emit('update:modelValue', null);
}

function keepOriginal(): void {
    emit('update:modelValue', originalMedia);
}

onBeforeUnmount(() => setLocalPreview(null));
</script>

<template>
    <div v-if="mode === 'form'" class="space-y-3">
        <div v-if="hasFile" class="flex items-center gap-3 rounded-md border border-line bg-raised p-2">
            <img
                v-if="isImage && previewUrl"
                :src="previewUrl"
                :alt="t('preview_of', { name: fileName })"
                class="size-16 flex-none rounded border border-line bg-surface object-cover"
            />
            <div class="min-w-0 flex-1 text-sm">
                <a
                    v-if="storedMedia"
                    :href="storedMedia.url"
                    :download="storedMedia.name"
                    class="block truncate font-medium text-accent hover:underline"
                    :aria-label="t('download_file', { name: storedMedia.name })"
                >
                    {{ storedMedia.name }}
                </a>
                <template v-else-if="pendingUpload">
                    <span class="block truncate font-medium text-ink">{{ pendingUpload.name }}</span>
                    <span class="block text-muted">{{ t('file_ready', { name: pendingUpload.name }) }}</span>
                </template>
            </div>
            <button
                v-if="!field.readonly"
                type="button"
                class="flex-none rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-danger hover:bg-danger-soft"
                @click="remove"
            >
                {{ t('remove_file') }}
            </button>
        </div>

        <p v-if="isRemoved" class="flex flex-wrap items-center gap-2 text-sm text-muted">
            {{ t('file_removed') }}
            <button type="button" class="font-medium text-accent hover:underline" @click="keepOriginal">{{ t('undo_remove_file') }}</button>
        </p>

        <template v-if="!field.readonly">
            <div class="flex items-center gap-3">
                <input
                    :id="inputId"
                    type="file"
                    class="peer sr-only"
                    :accept="accept"
                    :disabled="busyText !== null"
                    :aria-invalid="invalid || uploadError !== null || undefined"
                    :aria-describedby="describedBy"
                    @change="upload"
                />
                <label
                    :for="inputId"
                    class="inline-flex cursor-pointer items-center rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control hover:bg-raised peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:cursor-not-allowed peer-disabled:opacity-60"
                >
                    {{ hasFile ? t('replace_file') : t('choose_file') }}
                </label>
            </div>

            <div v-if="acceptsUrls" class="space-y-1">
                <label :for="urlInputId" class="block text-sm text-muted">{{ t('media_from_url') }}</label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input
                        :id="urlInputId"
                        v-model="remoteUrl"
                        type="url"
                        inputmode="url"
                        autocomplete="off"
                        :class="inputClasses"
                        :placeholder="t('media_url_placeholder')"
                        :disabled="busyText !== null"
                        :aria-describedby="describedBy"
                        @keydown.enter.prevent="download"
                    />
                    <button
                        type="button"
                        class="flex-none rounded-md border border-line bg-surface px-3 py-2 text-sm font-medium text-ink shadow-control hover:bg-raised disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="busyText !== null || remoteUrl.trim() === ''"
                        @click="download"
                    >
                        {{ t('media_download') }}
                    </button>
                </div>
            </div>

            <p v-if="busyText" class="truncate text-sm text-muted" role="status">{{ busyText }}</p>
        </template>

        <p v-if="uploadError" class="text-sm text-danger" role="alert">{{ uploadError }}</p>
    </div>

    <span v-else-if="storedMedia" class="inline-flex max-w-full gap-2" :class="mode === 'detail' && isImage ? 'flex-col items-start' : 'items-center'">
        <img
            v-if="isImage"
            :src="storedMedia.preview_url"
            :alt="t('preview_of', { name: storedMedia.name })"
            :class="mode === 'index' ? 'size-8' : 'max-h-48 max-w-full'"
            class="rounded border border-line bg-surface object-cover"
            loading="lazy"
        />
        <a
            v-if="!isImage || mode === 'detail'"
            :href="storedMedia.url"
            :download="storedMedia.name"
            class="truncate text-accent hover:underline"
            :aria-label="t('download_file', { name: storedMedia.name })"
            @click.stop
        >
            {{ storedMedia.name }}
        </a>
    </span>
    <span v-else class="text-muted">{{ t('empty') }}</span>
</template>
