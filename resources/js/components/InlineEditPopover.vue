<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import AppButton from '@/components/AppButton.vue';
import ContentLocaleSwitcher from '@/components/ContentLocaleSwitcher.vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { asTranslations, contentLocales, mainContentLocale } from '@/lib/content';
import { t } from '@/lib/i18n';
import type { AdminRecord, FieldDefinition, ResourceDefinition } from '@/types';

/**
 * Edits one list cell in a popover anchored to it.
 *
 * The editor is the field component in form mode, so every core and plugin field works unchanged.
 * It uses the definition from `fields`, because that field writes the value, not the column.
 */
const props = defineProps<{
    resource: ResourceDefinition;
    record: AdminRecord;
    column: FieldDefinition;
    anchor: HTMLElement;
}>();

const emit = defineEmits<{ saved: [record: AdminRecord]; close: [] }>();

const field = computed(() => props.resource.fields.find((candidate) => candidate.attribute === props.column.attribute) ?? props.column);
/** The language being edited. It starts at the one the list shows, and the switcher changes it, keeping edits in every language. */
const locale = ref(window.AdminConfig.contentLocale in contentLocales() ? window.AdminConfig.contentLocale : mainContentLocale());
const showsLanguage = computed(() => field.value.translatable && Object.keys(contentLocales()).length > 1);
const isRequired = computed(() => field.value.required.update && (!field.value.translatable || locale.value === mainContentLocale()));

const panel = ref<HTMLElement>();
/** The value of a field that is not translatable. */
const value = ref<unknown>(null);
/** Every language of a translatable field, as loaded and then edited. */
const translations = ref<Record<string, unknown>>({});
const label = ref<string | Record<string, string> | undefined>(undefined);
const isLoading = ref(true);
const isSaving = ref(false);
const loadError = ref<string | null>(null);
const saveError = ref<string | null>(null);
const errors = ref<Record<string, string[]>>({});
const position = ref<{ top: number; left: number; maxWidth: number }>({ top: 0, left: 0, maxWidth: 384 });

const inputId = `inline-${props.column.attribute}`;
const headingId = `${inputId}-heading`;
const languageId = `${inputId}-language`;
const errorId = `${inputId}-error`;
/** The language of an error on a translatable field, the segment after its attribute, as in `title.en`. */
function errorLocale(key: string): string | null {
    const code = key.startsWith(`${field.value.attribute}.`) ? key.slice(field.value.attribute.length + 1).split('.')[0] : undefined;

    return field.value.translatable && code !== undefined && code in contentLocales() ? code : null;
}

const errorLocales = computed(() => [...new Set(Object.keys(errors.value).map(errorLocale).filter((code): code is string => code !== null))]);
/** The errors of the language shown, and those of no language. The switcher marks the other languages. */
const errorMessages = computed(() => [
    ...new Set(
        Object.entries(errors.value)
            .filter(([key]) => [null, locale.value].includes(errorLocale(key)))
            .flatMap(([, messages]) => messages),
    ),
]);
const shownValue = computed(() => (field.value.translatable ? (translations.value[locale.value] ?? null) : value.value));
const formValues = computed(() => ({ ...props.record.fields, [field.value.attribute]: submittedValue() }));

/** Errors keyed below the input, such as `0` for a multiple select's first choice, as the form passes them. */
const nestedErrors = computed(() => {
    const prefix = `${field.value.translatable ? `${field.value.attribute}.${locale.value}` : field.value.attribute}.`;

    return Object.fromEntries(
        Object.entries(errors.value)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, messages]) => [key.slice(prefix.length), messages]),
    );
});

/** A translatable field sends every language, with the edits made in each. */
function submittedValue(): unknown {
    return field.value.translatable ? { ...translations.value } : value.value;
}

function updateValue(updated: unknown): void {
    if (field.value.translatable) {
        translations.value = { ...translations.value, [locale.value]: updated };
    } else {
        value.value = updated;
    }
}

async function load(): Promise<void> {
    isLoading.value = true;
    loadError.value = null;

    try {
        const current = await api.inlineValue(props.resource.uri_key, props.record.id, field.value.attribute);

        translations.value = field.value.translatable ? { ...asTranslations(current.value) } : {};
        value.value = field.value.translatable ? null : current.value;
        label.value = current.label ?? undefined;
        isLoading.value = false;

        await nextTick();
        reposition();
        focusFirst();
    } catch (error) {
        loadError.value = (error as ApiError).message;
        isLoading.value = false;
    }
}

async function save(): Promise<void> {
    if (isLoading.value || isSaving.value || loadError.value) {
        return;
    }

    isSaving.value = true;
    saveError.value = null;
    errors.value = {};

    try {
        emit('saved', await api.updateInline(props.resource.uri_key, props.record.id, field.value.attribute, submittedValue()));
    } catch (error) {
        const apiError = error as ApiError;

        if (apiError.status === 422 && Object.keys(apiError.errors).length > 0) {
            errors.value = apiError.errors;

            if (errorLocales.value.length > 0 && !errorLocales.value.includes(locale.value)) {
                locale.value = errorLocales.value[0] as string;
            }
        } else {
            saveError.value = apiError.message;
        }

        await nextTick();
        reposition();
    } finally {
        isSaving.value = false;
    }
}

function focusables(): HTMLElement[] {
    return Array.from(
        panel.value?.querySelectorAll<HTMLElement>('input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), [tabindex]:not([tabindex="-1"])') ?? [],
    ).filter((element) => element.offsetParent !== null || element === document.activeElement);
}

function focusFirst(): void {
    (document.getElementById(inputId) ?? focusables()[0] ?? panel.value)?.focus();
}

/**
 * Keep Tab inside the popover, which is outside the table in the page, so focus never lands somewhere unexpected.
 */
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        save();

        return;
    }

    if (event.key !== 'Tab') {
        return;
    }

    const elements = focusables();
    const first = elements[0];
    const last = elements[elements.length - 1];

    if (!first || !last) {
        return;
    }

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

/**
 * Escape cancels, unless a control inside, such as an open dropdown or date picker, already used it.
 *
 * Child components register their document listeners first, because they mount first, so their handling runs before this.
 */
function onDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && !event.defaultPrevented && !isSaving.value) {
        event.preventDefault();
        emit('close');
    }
}

/** A click outside cancels, so a stray click never saves. */
function onDocumentPointerdown(event: PointerEvent): void {
    const target = event.target as Node;

    if (!isSaving.value && !panel.value?.contains(target) && !props.anchor.contains(target)) {
        emit('close');
    }
}

/**
 * Sit below the cell, or above it when there is no room, and stay inside the viewport at every width.
 */
function reposition(): void {
    const bounds = props.anchor.getBoundingClientRect();
    const gutter = 8;
    const maxWidth = Math.min(384, window.innerWidth - gutter * 2);
    const width = Math.min(panel.value?.offsetWidth ?? maxWidth, maxWidth);
    const height = panel.value?.offsetHeight ?? 0;
    const fitsBelow = window.innerHeight - bounds.bottom - gutter >= height || bounds.top - gutter < height;

    position.value = {
        top: fitsBelow ? bounds.bottom + 4 : Math.max(gutter, bounds.top - height - 4),
        left: Math.min(Math.max(gutter, bounds.left), window.innerWidth - width - gutter),
        maxWidth,
    };
}

let frame: number | undefined;

function scheduleReposition(): void {
    if (frame === undefined) {
        frame = window.requestAnimationFrame(() => {
            frame = undefined;
            reposition();
        });
    }
}

onMounted(() => {
    document.addEventListener('keydown', onDocumentKeydown);
    document.addEventListener('pointerdown', onDocumentPointerdown);
    window.addEventListener('scroll', scheduleReposition, { capture: true, passive: true });
    window.addEventListener('resize', scheduleReposition);
    reposition();
    panel.value?.focus();
    load();
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onDocumentKeydown);
    document.removeEventListener('pointerdown', onDocumentPointerdown);
    window.removeEventListener('scroll', scheduleReposition, { capture: true });
    window.removeEventListener('resize', scheduleReposition);

    if (frame !== undefined) {
        window.cancelAnimationFrame(frame);
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            ref="panel"
            role="dialog"
            :aria-labelledby="headingId"
            :aria-busy="isLoading || isSaving"
            tabindex="-1"
            class="fixed z-40 w-96 rounded-lg border border-line bg-surface text-sm text-ink shadow-overlay outline-none"
            :style="{ top: `${position.top}px`, left: `${position.left}px`, maxWidth: `${position.maxWidth}px` }"
            data-inline-editor
            @keydown="onKeydown"
        >
            <form novalidate @submit.prevent="save">
                <div class="p-3">
                    <div class="flex items-center justify-between gap-2">
                        <label :id="headingId" :for="inputId" class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-muted">
                            <span>
                                {{ field.label }}
                                <template v-if="isRequired">
                                    <span class="text-danger" aria-hidden="true">*</span>
                                    <span class="sr-only">{{ t('required') }}</span>
                                </template>
                            </span>
                        </label>
                        <template v-if="showsLanguage && !isLoading && !loadError">
                            <span :id="languageId" class="sr-only">{{ t('content_language') }}</span>
                            <ContentLocaleSwitcher v-model="locale" :labelledby="languageId" :error-locales="errorLocales" />
                        </template>
                    </div>

                    <div v-if="isLoading" class="mt-1.5">
                        <div class="h-9 animate-pulse rounded-md bg-line motion-reduce:animate-none" aria-hidden="true" />
                        <p class="sr-only" role="status">{{ t('inline_loading') }}</p>
                    </div>
                    <p v-else-if="loadError" role="alert" class="mt-1.5 rounded-md bg-danger-soft px-3 py-2 text-danger">{{ loadError }}</p>
                    <div v-else class="mt-1.5">
                        <component
                            :is="resolveField(field.component)"
                            :key="`${record.id}-${field.attribute}-${field.translatable ? locale : ''}`"
                            :field="field"
                            mode="form"
                            :model-value="shownValue"
                            :display-value="label"
                            :form-values="formValues"
                            :locale="locale"
                            :record-id="String(record.id)"
                            :input-id="inputId"
                            :described-by="errorMessages.length > 0 ? errorId : field.help ? `${inputId}-help` : undefined"
                            :invalid="errorMessages.length > 0"
                            :errors="nestedErrors"
                            @update:model-value="updateValue"
                        />
                        <ul v-if="errorMessages.length > 0" :id="errorId" role="alert" class="mt-1 text-danger">
                            <li v-for="message in errorMessages" :key="message">{{ message }}</li>
                        </ul>
                        <p v-else-if="field.help" :id="`${inputId}-help`" class="mt-1 text-muted">{{ field.help }}</p>
                    </div>

                    <p v-if="saveError" role="alert" class="mt-2 rounded-md bg-danger-soft px-3 py-2 text-danger">{{ saveError }}</p>
                </div>

                <div class="flex justify-end gap-2 rounded-b-lg border-t border-line bg-raised px-3 py-2">
                    <AppButton :disabled="isSaving" @click="emit('close')">{{ t('cancel') }}</AppButton>
                    <AppButton type="submit" variant="primary" :disabled="isLoading || isSaving || loadError !== null">
                        {{ isSaving ? t('inline_saving') : t('inline_save') }}
                    </AppButton>
                </div>
            </form>
        </div>
    </Teleport>
</template>
