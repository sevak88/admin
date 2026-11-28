<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { inputClasses } from '@/fields/styles';
import { api } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { FieldProps } from '@/types';

const props = defineProps<FieldProps>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const route = useRoute();
const editedRecordId = computed(() => (props.recordId !== undefined ? props.recordId : route.params.id ? String(route.params.id) : null));
const isEditing = computed(() => editedRecordId.value !== null);
const slug = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''));
const sourceAttribute = computed(() => (typeof props.field.meta.from === 'string' ? props.field.meta.from : null));
const isGenerating = ref(false);

/**
 * On a create form the slug follows its source until someone types in it. Edit forms never change it
 * by themselves, because the record's URL may already be in use.
 */
const isFollowing = ref(!isEditing.value && slug.value === '');

/**
 * The source text in the language this slug belongs to: the edited one for a translatable slug, the main one otherwise.
 */
const sourceText = computed(() => {
    if (sourceAttribute.value === null) {
        return '';
    }

    const value = props.formValues?.[sourceAttribute.value];

    if (value !== null && typeof value === 'object') {
        const locale = props.field.translatable ? props.locale : String(props.field.meta.main_locale ?? '');
        const translation = (value as Record<string, unknown>)[locale ?? ''];

        return typeof translation === 'string' ? translation : '';
    }

    return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
});

let generateTimer: number | undefined;
let latestRequest = 0;

/**
 * Only the latest request applies, so a slow answer for older text cannot replace a newer one.
 */
async function generate(text: string): Promise<void> {
    const requestNumber = ++latestRequest;

    isGenerating.value = true;

    try {
        const generated = await api.generateSlug(String(route.params.resource), props.field.attribute, text, editedRecordId.value);

        if (requestNumber === latestRequest) {
            emit('update:modelValue', generated === '' ? null : generated);
        }
    } catch {
        // The slug keeps its current value. Validation reports a problem when the form is saved.
    } finally {
        if (requestNumber === latestRequest) {
            isGenerating.value = false;
        }
    }
}

watch(sourceText, (text) => {
    if (!isFollowing.value || props.field.readonly) {
        return;
    }

    window.clearTimeout(generateTimer);
    generateTimer = window.setTimeout(() => generate(text), 300);
});

/**
 * Keep typed slugs valid while typing: lowercase, hyphens for spaces, and nothing outside a-z, 0-9 and hyphens.
 * A trailing hyphen stays, so the next word can follow it.
 */
function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const normalized = input.value
        .toLowerCase()
        .replace(/[\s_]+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-{2,}/g, '-')
        .replace(/^-/, '');

    if (normalized !== input.value) {
        input.value = normalized;
    }

    isFollowing.value = !isEditing.value && normalized === '';
    latestRequest++;
    window.clearTimeout(generateTimer);
    emit('update:modelValue', normalized === '' ? null : normalized);
}

/** A trailing hyphen left from typing is dropped once the input loses focus. */
function onBlur(): void {
    if (slug.value.endsWith('-')) {
        emit('update:modelValue', slug.value.replace(/-+$/, '') || null);
    }
}

function regenerate(): void {
    isFollowing.value = !isEditing.value;
    window.clearTimeout(generateTimer);
    generate(sourceText.value);
}

onBeforeUnmount(() => window.clearTimeout(generateTimer));
</script>

<template>
    <div v-if="mode === 'form'" class="flex items-center gap-2">
        <input
            :id="inputId"
            type="text"
            :value="slug"
            :disabled="field.readonly"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            :aria-busy="isGenerating || undefined"
            :class="[inputClasses, 'font-mono']"
            @input="onInput"
            @blur="onBlur"
        />
        <button
            v-if="sourceAttribute !== null && !field.readonly && (isEditing || !isFollowing)"
            type="button"
            data-slug-generate
            class="flex-none rounded-md border border-line bg-surface px-3 py-2 text-sm font-medium text-ink hover:bg-raised disabled:opacity-50"
            :disabled="isGenerating || sourceText.trim() === ''"
            @click="regenerate"
        >
            {{ t('slug_generate') }}
        </button>
    </div>
    <span v-else-if="slug === ''" class="text-muted">{{ t('empty') }}</span>
    <span v-else class="font-mono text-sm break-all">{{ slug }}</span>
</template>
