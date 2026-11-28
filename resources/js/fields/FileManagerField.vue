<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AppFileManager from '@/components/AppFileManager.vue';
import { t } from '@/lib/i18n';
import type { FieldProps, StoredFile } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: StoredFile | null] }>();

const route = useRoute();
const isBrowsing = ref(false);

const isStoredFile = (value: unknown): value is StoredFile =>
    typeof value === 'object' && value !== null && typeof (value as StoredFile).path === 'string' && typeof (value as StoredFile).url === 'string';

const storedFile = computed(() => (isStoredFile(props.modelValue) ? props.modelValue : null));
const isImage = computed(() => props.field.meta.image === true || /\.(avif|bmp|gif|jpe?g|png|webp)$/i.test(storedFile.value?.name ?? ''));
const accept = computed(() => (typeof props.field.meta.accept === 'string' ? props.field.meta.accept : undefined));
const recordId = computed(() => (route.params.id ? String(route.params.id) : null));
const initialDirectory = computed(() => (storedFile.value ? storedFile.value.path.split('/').slice(0, -1).join('/') : ''));

function choose(file: StoredFile): void {
    isBrowsing.value = false;
    emit('update:modelValue', file);
}
</script>

<template>
    <div v-if="mode === 'form'" class="space-y-2">
        <div v-if="storedFile" class="flex items-center gap-3 rounded-md border border-line bg-raised p-2">
            <img
                v-if="isImage"
                :src="storedFile.url"
                :alt="t('preview_of', { name: storedFile.name })"
                class="size-14 flex-none rounded border border-line bg-surface object-cover"
            />
            <a
                :href="storedFile.url"
                :download="storedFile.name"
                class="min-w-0 flex-1 truncate text-sm font-medium text-accent hover:underline"
                :aria-label="t('download_file', { name: storedFile.name })"
            >
                {{ storedFile.path }}
            </a>
            <button
                v-if="!field.readonly"
                type="button"
                class="flex-none rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-danger hover:bg-danger-soft"
                @click="emit('update:modelValue', null)"
            >
                {{ t('remove_file') }}
            </button>
        </div>

        <button
            v-if="!field.readonly"
            :id="inputId"
            type="button"
            class="inline-flex items-center rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control hover:bg-raised aria-invalid:border-danger"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            @click="isBrowsing = true"
        >
            {{ t('browse_files') }}
        </button>

        <AppFileManager
            :open="isBrowsing"
            :uri-key="String(route.params.resource)"
            :attribute="field.attribute"
            :title="field.label"
            :record-id="recordId"
            :accept="accept"
            :initial-directory="initialDirectory"
            @close="isBrowsing = false"
            @pick="choose"
        />
    </div>

    <span
        v-else-if="storedFile"
        class="inline-flex max-w-full gap-2"
        :class="mode === 'detail' && isImage ? 'flex-col items-start' : 'items-center'"
    >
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
