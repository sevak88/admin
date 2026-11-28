<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldProps, StoredFile } from '@/types';

interface PendingUpload {
    token: string;
    name: string;
}

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: StoredFile | PendingUpload | null] }>();

const route = useRoute();
const uploadingName = ref<string | null>(null);
const uploadError = ref<string | null>(null);
const localPreview = ref<string | null>(null);

const isStoredFile = (value: unknown): value is StoredFile =>
    typeof value === 'object' && value !== null && typeof (value as StoredFile).path === 'string' && typeof (value as StoredFile).url === 'string';

const isPendingUpload = (value: unknown): value is PendingUpload =>
    typeof value === 'object' && value !== null && typeof (value as PendingUpload).token === 'string';

/** The file the record had when the form opened, so a removal can be undone. */
const originalFile = isStoredFile(props.modelValue) ? props.modelValue : null;

const storedFile = computed(() => (isStoredFile(props.modelValue) ? props.modelValue : null));
const pendingUpload = computed(() => (isPendingUpload(props.modelValue) ? props.modelValue : null));
const isImage = computed(() => props.field.meta.image === true);
const accept = computed(() => (typeof props.field.meta.accept === 'string' ? props.field.meta.accept : undefined));
const isRemoved = computed(() => originalFile !== null && props.modelValue === null);
const previewUrl = computed(() => (pendingUpload.value ? localPreview.value : (storedFile.value?.url ?? null)));
const hasFile = computed(() => storedFile.value !== null || pendingUpload.value !== null);

function setLocalPreview(file: File | null): void {
    if (localPreview.value) {
        URL.revokeObjectURL(localPreview.value);
    }

    localPreview.value = file && isImage.value ? URL.createObjectURL(file) : null;
}

async function upload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    input.value = '';

    if (!file) {
        return;
    }

    uploadError.value = null;
    uploadingName.value = file.name;

    try {
        const recordId = route.params.id ? String(route.params.id) : null;
        const result = await api.uploadFile(String(route.params.resource), props.field.attribute, file, recordId);

        setLocalPreview(file);
        emit('update:modelValue', { token: result.token, name: result.name });
    } catch (error) {
        const failure = error as { message: string; errors?: Record<string, string[]> };

        uploadError.value = failure.errors?.file?.[0] ?? failure.message;
    } finally {
        uploadingName.value = null;
    }
}

function remove(): void {
    setLocalPreview(null);
    uploadError.value = null;
    emit('update:modelValue', null);
}

function keepOriginal(): void {
    emit('update:modelValue', originalFile);
}

onBeforeUnmount(() => setLocalPreview(null));
</script>

<template>
    <div v-if="mode === 'form'" class="space-y-2">
        <div v-if="hasFile" class="flex items-center gap-3 rounded-md border border-line bg-raised p-2">
            <img
                v-if="isImage && previewUrl"
                :src="previewUrl"
                :alt="t('preview_of', { name: storedFile?.name ?? pendingUpload?.name ?? '' })"
                class="size-14 flex-none rounded border border-line bg-surface object-cover"
            />
            <div class="min-w-0 flex-1 text-sm">
                <a
                    v-if="storedFile"
                    :href="storedFile.url"
                    :download="storedFile.name"
                    class="block truncate font-medium text-accent hover:underline"
                    :aria-label="t('download_file', { name: storedFile.name })"
                >
                    {{ storedFile.name }}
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

        <div v-if="!field.readonly" class="flex items-center gap-3">
            <input
                :id="inputId"
                type="file"
                class="peer sr-only"
                :accept="accept"
                :disabled="uploadingName !== null"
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
            <span v-if="uploadingName" class="truncate text-sm text-muted" role="status">{{ t('uploading_file', { name: uploadingName }) }}</span>
        </div>

        <p v-if="uploadError" class="text-sm text-danger" role="alert">{{ uploadError }}</p>
    </div>

    <span v-else-if="storedFile" class="inline-flex max-w-full gap-2" :class="mode === 'detail' && isImage ? 'flex-col items-start' : 'items-center'">
        <img
            v-if="isImage"
            :src="storedFile.url"
            :alt="t('preview_of', { name: storedFile.name })"
            :class="mode === 'index' ? 'size-8' : 'max-h-48 max-w-full'"
            class="rounded border border-line bg-surface object-cover"
            loading="lazy"
        />
        <a
            v-if="!isImage || mode === 'detail'"
            :href="storedFile.url"
            :download="storedFile.name"
            class="truncate text-accent hover:underline"
            :aria-label="t('download_file', { name: storedFile.name })"
            @click.stop
        >
            {{ storedFile.name }}
        </a>
    </span>
    <span v-else class="text-muted">{{ t('empty') }}</span>
</template>
