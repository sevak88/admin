<script setup lang="ts">
import { CircleAlert, Copy, LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ContentLocaleSwitcher from '@/components/ContentLocaleSwitcher.vue';
import FormLayout from '@/components/FormLayout.vue';
import FormSkeleton from '@/components/FormSkeleton.vue';
import { resolveField } from '@/fields/registry';
import { type AfterSave, rememberAfterSave, rememberedAfterSave } from '@/lib/afterSave';
import { api, ApiError } from '@/lib/api';
import { testConditions } from '@/lib/conditions';
import { asTranslations, contentLocales, emptyTranslations, mainContentLocale } from '@/lib/content';
import { t } from '@/lib/i18n';
import { type LayoutNode, layoutNodes, widestColumns } from '@/lib/layout';
import { resolvePart } from '@/lib/parts';
import { showNotice, useResource } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import FormFooterPart from '@/parts/FormFooterPart.vue';
import FormHeaderPart from '@/parts/FormHeaderPart.vue';
import FormTabsPart from '@/parts/FormTabsPart.vue';
import type { AdminRecord, FieldDefinition, ResourceTab } from '@/types';

const route = useRoute();
const router = useRouter();
const uriKey = computed(() => String(route.params.resource));
const recordId = computed(() => (route.params.id ? String(route.params.id) : null));
/** The record a create form copies, from `?duplicate=`, or null. */
const duplicateOf = computed(() => (!recordId.value && typeof route.query.duplicate === 'string' && route.query.duplicate !== '' ? route.query.duplicate : null));
/** The copied record's title, shown above the form once its values have loaded. */
const duplicatedTitle = ref<string | null>(null);
const resource = useResource(() => uriKey.value);

const values = ref<Record<string, unknown>>({});
const labels = ref<Record<string, string | Record<string, string>>>({});
const errors = ref<Record<string, string[]>>({});
const formError = ref<string | null>(null);
const isLoading = ref(false);
const hasLoadFailed = ref(false);
/** Whether the record being edited may be viewed, for the View button. The edit response sends its abilities. */
const canViewRecord = ref(false);
const formHeader = resolvePart('form-header', FormHeaderPart);
const formTabsPart = resolvePart('form-tabs', FormTabsPart);
const formFooter = resolvePart('form-footer', FormFooterPart);
const errorPanel = ref<HTMLElement>();
const isSaving = ref(false);
/** Shown a moment after a save starts, so a quick save does not flash the overlay. */
const showsSavingOverlay = ref(false);
let savingOverlayTimer: number | undefined;

watch(isSaving, (saving) => {
    window.clearTimeout(savingOverlayTimer);

    if (saving) {
        savingOverlayTimer = window.setTimeout(() => (showsSavingOverlay.value = true), 150);
    } else {
        showsSavingOverlay.value = false;
    }
});
/** Where Save goes afterwards, as last chosen in this browser. */
const afterSave = ref<AfterSave>(rememberedAfterSave());
const languages = Object.entries(contentLocales());
const activeLocale = ref(mainContentLocale());

const errorList = computed(() =>
    Object.entries(errors.value).map(([attribute, messages]) => ({ attribute, message: messages[0] })),
);
const canShowForm = computed(() => (recordId.value ? !hasLoadFailed.value : Boolean(resource.value?.abilities.create)));
/** Definitions the server sent again for fields with `dependsOn()`, as their callbacks change them for the values on the form. */
const refreshedFields = ref<Record<string, FieldDefinition>>({});
const resourceFields = computed(() => (resource.value?.fields ?? []).map((field) => refreshedFields.value[field.attribute] ?? field));
/** Fields whose `showWhen()` condition fails for the values on the form, tested again on every change. */
const conditions = computed(() => testConditions(resourceFields.value, values.value));
const hiddenByCondition = computed(() => conditions.value.hidden);
/** Every field of this form, including those a condition hides for now, which still start with their defaults. */
const formFields = computed(() => resourceFields.value.filter((field) => field.visibility[recordId.value ? 'update' : 'create']));
/** The fields drawn. A `Hidden` field has no input, and its value is sent all the same. */
const fields = computed(() => formFields.value.filter((field) => !hiddenByCondition.value.has(field.attribute) && field.meta.hidden_input !== true));

/** Whether the form holds loaded values, so changes from now on are people's own. */
const areValuesReady = ref(false);
const refreshTimers: Record<string, number> = {};
const refreshRequests: Record<string, number> = {};

const dependentFields = computed(() =>
    (resource.value?.fields ?? []).filter((field) => (field.depends_on ?? []).length > 0 && field.visibility[recordId.value ? 'update' : 'create']),
);

function dependencyValues(field: FieldDefinition): Record<string, unknown> {
    return Object.fromEntries((field.depends_on ?? []).map((attribute) => [attribute, values.value[attribute] ?? null]));
}

/**
 * After a change, a relationship value is cleared, because its choices may no longer include it, and a select keeps only
 * values its new options still have. The server checks both again when saving.
 */
function clearRelationshipValue(field: FieldDefinition): void {
    if (field.translatable) {
        return;
    }

    if (field.component === 'belongs-to') {
        values.value[field.attribute] = null;
        delete labels.value[field.attribute];
    } else if (field.component === 'belongs-to-many' || field.component === 'belongs-to-many-pivot') {
        values.value[field.attribute] = [];
        delete labels.value[field.attribute];
    }
}

function keepOfferedOptions(definition: FieldDefinition): void {
    const options = definition.meta.options;

    if (definition.translatable || definition.component !== 'select' || !Array.isArray(options)) {
        return;
    }

    const offered = new Set(options.map((option: { value: unknown }) => String(option.value)));
    const value = values.value[definition.attribute];

    if (Array.isArray(value)) {
        values.value[definition.attribute] = value.filter((choice) => offered.has(String(choice)));
    } else if (value !== null && value !== undefined && !offered.has(String(value))) {
        values.value[definition.attribute] = null;
    }
}

/**
 * Only the latest answer for a field applies. A failed refresh keeps the previous definition, and saving still validates.
 */
async function refreshDependentField(field: FieldDefinition, keepsOnlyOffered: boolean): Promise<void> {
    const requestNumber = (refreshRequests[field.attribute] ?? 0) + 1;

    refreshRequests[field.attribute] = requestNumber;

    try {
        const definition = await api.refreshField(uriKey.value, field.attribute, dependencyValues(field), recordId.value);

        if (refreshRequests[field.attribute] !== requestNumber) {
            return;
        }

        refreshedFields.value = { ...refreshedFields.value, [field.attribute]: definition };

        if (keepsOnlyOffered) {
            keepOfferedOptions(definition);
        }
    } catch {
        // The field keeps its last definition.
    }
}

function refreshDependentFields(): void {
    for (const field of dependentFields.value) {
        void refreshDependentField(field, false);
    }
}

/** The values each dependent field reads, so a change to one of them refreshes only the fields that read it. */
const dependencyKeys = computed(() => Object.fromEntries(dependentFields.value.map((field) => [field.attribute, JSON.stringify(dependencyValues(field))])));

watch(
    dependencyKeys,
    (current, previous) => {
        if (!areValuesReady.value) {
            return;
        }

        for (const field of dependentFields.value) {
            if (current[field.attribute] === previous?.[field.attribute]) {
                continue;
            }

            clearRelationshipValue(field);
            window.clearTimeout(refreshTimers[field.attribute]);
            refreshTimers[field.attribute] = window.setTimeout(() => void refreshDependentField(field, true), 300);
        }
    },
    { flush: 'sync' },
);

onBeforeUnmount(() => Object.values(refreshTimers).forEach((timer) => window.clearTimeout(timer)));
/** Fields outside every tab share this key, which a host tab key can never be, because hosts cannot set it. */
const GENERAL_TAB = '__general';
const activeTab = ref<string>(GENERAL_TAB);

/**
 * Tabs with at least one field in this form. A resource without tabs gets none, so its form is unchanged.
 */
const formTabs = computed<ResourceTab[]>(() => {
    const declared = resource.value?.tabs ?? [];

    if (declared.length === 0) {
        return [];
    }

    const general = fields.value.some((field) => field.tab === null) ? [{ key: GENERAL_TAB, label: t('general_tab') }] : [];

    return [...general, ...declared.filter((tab) => fields.value.some((field) => field.tab === tab.key))];
});

/** Without tabs, every field is in one panel. */
const panels = computed<ResourceTab[]>(() => (formTabs.value.length > 0 ? formTabs.value : [{ key: GENERAL_TAB, label: '' }]));

const tabKeyOf = (field: FieldDefinition): string => (formTabs.value.length > 0 ? (field.tab ?? GENERAL_TAB) : GENERAL_TAB);

/**
 * Mark a label when its rules need a value, which for a translatable field is only in the main locale.
 */
function isMarkedRequired(field: FieldDefinition): boolean {
    const isRequired = field.required?.[recordId.value ? 'update' : 'create'] ?? false;

    return isRequired && (!field.translatable || activeLocale.value === mainContentLocale());
}

function fieldsInTab(key: string): FieldDefinition[] {
    return fields.value.filter((field) => tabKeyOf(field) === key);
}

/** What a panel draws: the fields and the layout around them that show for the values on the form. */
function nodesInTab(key: string): LayoutNode[] {
    if (!resource.value) {
        return [];
    }

    return layoutNodes(resource.value, fields.value, conditions.value.passes, formTabs.value.length === 0 ? undefined : key === GENERAL_TAB ? null : key);
}

/** Three or more columns need the width that tabs already have. */
const isWide = computed(() => formTabs.value.length > 0 || widestColumns(resource.value?.layout ?? []) > 2);

function tabOfAttribute(attribute: string): string | null {
    const field = fields.value.find((candidate) => candidate.attribute === attribute);

    return field ? tabKeyOf(field) : null;
}

function tabHasErrors(key: string): boolean {
    return Object.keys(errors.value).some((errorKey) => tabOfAttribute(errorKey.split('.')[0]) === key);
}

/**
 * Keep the tab in the address with replace, so a reload keeps it and Back still leaves the form.
 */
function selectTab(key: string): void {
    activeTab.value = key;

    const query = { ...route.query };

    if (key === formTabs.value[0]?.key) {
        delete query.tab;
    } else {
        query.tab = key;
    }

    void router.replace({ query });
}

function restoreTab(): void {
    const requested = typeof route.query.tab === 'string' ? route.query.tab : null;

    activeTab.value = formTabs.value.find((tab) => tab.key === requested)?.key ?? formTabs.value[0]?.key ?? GENERAL_TAB;
}

/** The language control only shows on a tab with a translatable field, so it never does nothing. */
const showsLanguagesHere = computed(() => showsLanguages.value && fieldsInTab(activeTab.value).some((field) => field.translatable));

const activeTabLabel = computed(() => formTabs.value.find((tab) => tab.key === activeTab.value)?.label ?? '');
const activeTabPosition = computed(() => formTabs.value.findIndex((tab) => tab.key === activeTab.value) + 1);

const tabsWithErrors = computed(() => formTabs.value.map((tab) => ({ ...tab, hasErrors: tabHasErrors(tab.key) })));

const localesWithErrors = computed(() => languages.map(([locale]) => locale).filter((locale) => languageHasErrors(locale)));

const showsLanguages = computed(() => languages.length > 1 && fields.value.some((field) => field.translatable));
const heading = computed(() => {
    const name = resource.value?.singular_label.toLowerCase() ?? '';

    return t(recordId.value ? 'edit_named' : 'create_named', { name });
});

/**
 * Return to the page that opened the form, which keeps a list's search, sort and page.
 *
 * A form opened directly by URL has no previous page, so it goes to the list.
 */
function inputKey(field: FieldDefinition): string {
    return field.translatable ? `${field.attribute}.${activeLocale.value}` : field.attribute;
}

/**
 * Errors on the whole map, such as a missing value, show in every language.
 *
 * A list value, such as a multiple select, gets errors per item, keyed `attribute.0`, which show on the field too.
 */
function fieldErrors(field: FieldDefinition): string[] | undefined {
    const directErrors = errors.value[inputKey(field)] ?? (field.translatable ? errors.value[field.attribute] : undefined);

    if (directErrors || field.translatable || field.meta.owns_item_errors) {
        return directErrors;
    }

    const itemErrors = Object.entries(errors.value)
        .filter(([key]) => key.startsWith(`${field.attribute}.`))
        .flatMap(([, messages]) => messages);

    return itemErrors.length > 0 ? itemErrors : undefined;
}

/**
 * Errors below the field's input, keyed by the rest of the path, such as `0.question` for `faq.0.question`.
 */
function nestedErrors(field: FieldDefinition): Record<string, string[]> {
    const prefix = `${inputKey(field)}.`;

    return Object.fromEntries(
        Object.entries(errors.value)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, messages]) => [key.slice(prefix.length), messages]),
    );
}

/**
 * The language of an error on a translatable field is the segment after its attribute, as in `title.en` or `tips.hy.0.text`.
 */
function localeOfErrorKey(key: string): string | null {
    const [attribute, locale] = key.split('.');
    const field = fields.value.find((candidate) => candidate.attribute === attribute);

    return field?.translatable && locale !== undefined && locale in contentLocales() ? locale : null;
}

function fieldValue(field: FieldDefinition): unknown {
    return field.translatable ? (asTranslations(values.value[field.attribute])[activeLocale.value] ?? null) : values.value[field.attribute];
}

function setFieldValue(field: FieldDefinition, value: unknown): void {
    values.value[field.attribute] = field.translatable
        ? { ...asTranslations(values.value[field.attribute]), [activeLocale.value]: value }
        : value;
}

function languageHasErrors(locale: string): boolean {
    return Object.keys(errors.value).some((key) => localeOfErrorKey(key) === locale);
}

function leaveForm(): void {
    if (window.history.state?.back) {
        router.back();

        return;
    }

    router.replace({ name: 'records.index', params: { resource: uriKey.value } });
}

/**
 * Start a create form with values from the URL, such as `?fill[category]=5&label[category]=Design`, which the
 * Create button of a HasMany list sends. Only fields on this form that are not translatable take a value.
 */
function applyPrefill(): void {
    const asKey = (value: string): string | number => (/^\d+$/.test(value) ? Number(value) : value);

    for (const field of formFields.value) {
        const value = route.query[`fill[${field.attribute}]`];
        const morphType = route.query[`fill[${field.attribute}][type]`];
        const morphId = route.query[`fill[${field.attribute}][id]`];
        const label = route.query[`label[${field.attribute}]`];

        if (field.translatable || field.readonly) {
            continue;
        }

        // A MorphTo field, from a MorphMany list's Create button, takes the type and the key.
        if (typeof morphType === 'string' && typeof morphId === 'string') {
            values.value[field.attribute] = { type: morphType, id: asKey(morphId) };
        } else if (typeof value === 'string') {
            values.value[field.attribute] = asKey(value);
        } else {
            continue;
        }

        if (typeof label === 'string') {
            labels.value[field.attribute] = label;
        }
    }
}

/**
 * Start a create form with a copy of another record's values. Fields the copy leaves out keep their defaults.
 */
async function applyDuplicate(id: string): Promise<void> {
    isLoading.value = true;

    try {
        const copy = await api.duplicateValues(uriKey.value, id);

        values.value = { ...values.value, ...copy.fields };
        labels.value = { ...labels.value, ...copy.labels };
        duplicatedTitle.value = copy.title;
    } catch (error) {
        formError.value = (error as ApiError).message;
        hasLoadFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

async function loadValues(): Promise<void> {
    areValuesReady.value = false;
    refreshedFields.value = {};
    canViewRecord.value = false;
    duplicatedTitle.value = null;
    values.value = {};
    labels.value = {};
    errors.value = {};
    formError.value = null;
    hasLoadFailed.value = false;
    activeLocale.value = mainContentLocale();
    restoreTab();

    if (!recordId.value) {
        for (const field of formFields.value) {
            if (field.translatable) {
                values.value[field.attribute] = emptyTranslations(field.default);
            } else if (field.default !== null) {
                values.value[field.attribute] = field.default;
            }
        }

        applyPrefill();

        if (duplicateOf.value) {
            await applyDuplicate(duplicateOf.value);
        }

        areValuesReady.value = true;
        refreshDependentFields();

        return;
    }

    isLoading.value = true;

    try {
        const record = await api.editableRecord(uriKey.value, recordId.value);

        values.value = record.fields;
        labels.value = record.labels;
        canViewRecord.value = record.abilities.view;
        areValuesReady.value = true;
        refreshDependentFields();
    } catch (error) {
        formError.value = (error as ApiError).message;
        hasLoadFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

/**
 * The save button can be far below the panel, so bring it into view and announce it.
 */
async function showErrorPanel(): Promise<void> {
    await nextTick();

    errorPanel.value?.scrollIntoView({ block: 'center' });
    errorPanel.value?.focus({ preventScroll: true });
}

/**
 * An error in another language switches to it first, so its input exists.
 */
async function focusField(key: string): Promise<void> {
    const locale = localeOfErrorKey(key);
    const tab = tabOfAttribute(key.split('.')[0]);

    if (tab !== null && formTabs.value.length > 0 && tab !== activeTab.value) {
        selectTab(tab);
        await nextTick();
    }

    if (locale !== null) {
        activeLocale.value = locale;
        await nextTick();
    }

    const input =
        document.getElementById(`field-${key}`) ??
        document.getElementById(`field-${key}.${activeLocale.value}`) ??
        document.getElementById(`field-${key.split('.')[0]}`);

    // A container that hides the input, such as a collapsed repeater item, opens itself on this event.
    if (input && input.offsetParent === null) {
        input.dispatchEvent(new CustomEvent('admin-reveal', { bubbles: true }));
        await nextTick();
    }

    input?.scrollIntoView({ block: 'center' });
    input?.focus({ preventScroll: true });
}

/**
 * Save with an option from the footer's menu, which is remembered for the next form.
 */
function saveWith(option: AfterSave): void {
    afterSave.value = option;
    rememberAfterSave(option);
    void save();
}

/**
 * Go where the chosen option says. When the record cannot be viewed or edited, go to the list instead.
 */
async function goAfterSave(record: AdminRecord): Promise<void> {
    if (afterSave.value === 'view' && record.abilities.view) {
        await router.replace({ name: 'records.show', params: { resource: uriKey.value, id: record.id } });

        return;
    }

    if (afterSave.value === 'stay' && record.abilities.update) {
        // A new record, or one whose route key changed, such as a slug, opens on its own edit form.
        if (String(record.id) !== recordId.value) {
            await router.replace({ name: 'records.edit', params: { resource: uriKey.value, id: record.id } });

            return;
        }

        await reloadValues();

        return;
    }

    goToList();
}

/**
 * Show the saved values, as the server cleaned them, on the same tab and language.
 */
async function reloadValues(): Promise<void> {
    try {
        const record = await api.editableRecord(uriKey.value, String(recordId.value));

        areValuesReady.value = false;
        values.value = record.fields;
        labels.value = record.labels;
        canViewRecord.value = record.abilities.view;
        areValuesReady.value = true;
        refreshDependentFields();
    } catch (error) {
        formError.value = (error as ApiError).message;
    }
}

/**
 * Go back when the form was opened from this resource's list, which keeps its filters and page,
 * or from a Create button that filled in values, such as a related list. Otherwise open the list.
 */
function goToList(): void {
    const back: unknown = window.history.state?.back;
    const previous = typeof back === 'string' ? router.resolve(back) : null;
    const cameFromList = previous?.name === 'records.index' && previous.params.resource === uriKey.value;
    const cameFromPrefill = duplicateOf.value !== null || Object.keys(route.query).some((key) => key.startsWith('fill['));

    if (previous && (cameFromList || cameFromPrefill)) {
        router.back();

        return;
    }

    void router.replace({ name: 'records.index', params: { resource: uriKey.value } });
}

async function save(): Promise<void> {
    isSaving.value = true;
    errors.value = {};
    formError.value = null;

    try {
        const record = recordId.value
            ? await api.updateRecord(uriKey.value, recordId.value, values.value)
            : await api.createRecord(uriKey.value, values.value);

        showNotice(t('saved', { title: record.title }));
        await goAfterSave(record);
    } catch (error) {
        const apiError = error as ApiError;

        errors.value = apiError.errors;
        formError.value = apiError.status === 422 ? t('fix_fields') : apiError.message;

        const firstTabWithErrors = formTabs.value.find((tab) => tabHasErrors(tab.key));

        if (firstTabWithErrors && !tabHasErrors(activeTab.value)) {
            selectTab(firstTabWithErrors.key);
        }

        await showErrorPanel();
    } finally {
        isSaving.value = false;
    }
}

watch([uriKey, recordId, duplicateOf], loadValues, { immediate: true });
watch(formTabs, restoreTab);
</script>

<template>
    <NotFoundPage v-if="!resource" />
    <div v-else :class="isWide ? 'max-w-5xl' : 'max-w-2xl'">
        <component :is="formHeader" :resource="resource" :heading="heading" :record-id="recordId ?? null" />

        <p v-if="duplicatedTitle" class="mt-3 flex items-center gap-2 text-sm text-muted" data-duplicate-of>
            <Copy class="size-4 flex-none" aria-hidden="true" />
            {{ t('duplicate_of', { title: duplicatedTitle }) }}
        </p>

        <div
            v-if="formError"
            ref="errorPanel"
            role="alert"
            tabindex="-1"
            data-form-errors
            class="mt-5 flex gap-3 rounded-lg border border-danger/30 bg-danger-soft p-4 text-sm text-ink outline-none"
        >
            <CircleAlert class="mt-0.5 size-5 flex-none text-danger" aria-hidden="true" />
            <div class="min-w-0">
                <p :class="errorList.length ? 'sr-only' : 'font-medium'">{{ formError }}</p>
                <ul v-if="errorList.length" class="flex flex-col gap-1">
                    <li v-for="error in errorList" :key="error.attribute">
                        <button type="button" class="text-left text-danger underline underline-offset-2 hover:no-underline" @click="focusField(error.attribute)">
                            {{ error.message }}
                        </button>
                    </li>
                </ul>
            </div>
        </div>
        <template v-if="isLoading">
            <p role="status" class="sr-only">{{ t('loading_named', { name: resource.singular_label.toLowerCase() }) }}</p>
            <FormSkeleton :fields="fieldsInTab(formTabs.length > 0 ? activeTab : GENERAL_TAB)" :tab-count="formTabs.length" />
        </template>

        <p v-else-if="!recordId && !canShowForm" role="alert" class="mt-4 text-sm text-danger">{{ t('error_forbidden') }}</p>

        <form v-else-if="canShowForm" class="mt-5 rounded-lg bg-surface shadow-card" novalidate @submit.prevent="save">
            <!-- While saving, the fields are inert and dimmed under a status, so nothing changes during the request. The status sits outside the inert part, so it is announced. -->
            <div class="relative">
                <div
                    :class="formTabs.length > 0 ? 'md:grid md:grid-cols-[13rem_minmax(0,1fr)]' : ''"
                    :inert="isSaving"
                    :aria-busy="isSaving"
                    data-form-body
                >
                    <component :is="formTabsPart" v-if="formTabs.length > 0" :tabs="tabsWithErrors" :active="activeTab" @select="selectTab" />

                    <div class="min-w-0">
                        <div v-if="formTabs.length > 0 || showsLanguages" class="flex min-h-16 items-center gap-3 border-b border-line-soft px-6 py-3">
                            <div v-if="formTabs.length > 0" class="min-w-0 flex-1">
                                <h2 class="truncate text-base font-semibold">{{ activeTabLabel }}</h2>
                                <p class="mt-0.5 text-xs text-muted">{{ t('tab_position', { current: activeTabPosition, total: formTabs.length }) }}</p>
                            </div>
                            <span v-else id="content-language" class="flex-1 text-sm text-muted">{{ t('content_language') }}</span>

                            <template v-if="showsLanguagesHere">
                                <span v-if="formTabs.length > 0" id="content-language" class="sr-only">{{ t('content_language') }}</span>
                                <ContentLocaleSwitcher v-model="activeLocale" labelledby="content-language" :error-locales="localesWithErrors" />
                            </template>
                        </div>

                        <div
                            v-for="panel in panels"
                            v-show="formTabs.length === 0 || activeTab === panel.key"
                            :id="formTabs.length > 0 ? `tab-panel-${panel.key}` : undefined"
                            :key="panel.key"
                            :role="formTabs.length > 0 ? 'tabpanel' : undefined"
                            :aria-labelledby="formTabs.length > 0 ? `tab-${panel.key}` : undefined"
                            :tabindex="formTabs.length > 0 ? 0 : undefined"
                            class="flex flex-col gap-6 p-6 focus-visible:outline-2 focus-visible:outline-accent"
                        >
                            <FormLayout :nodes="nodesInTab(panel.key)" :errors="errors" :heading-level="formTabs.length > 0 ? 3 : 2">
                                <template #field="{ field }">
                                    <div class="min-w-0">
                                        <label :for="`field-${inputKey(field)}`" class="flex items-center gap-1.5 text-sm font-medium">
                                            <span>
                                                {{ field.label }}
                                                <template v-if="isMarkedRequired(field)">
                                                    <span class="text-danger" aria-hidden="true">*</span>
                                                    <span class="sr-only">{{ t('required') }}</span>
                                                </template>
                                            </span>
                                            <span v-if="field.translatable && showsLanguages" class="rounded bg-raised px-1.5 py-px text-xs font-medium text-muted uppercase">
                                                <span aria-hidden="true">{{ activeLocale }}</span>
                                                <span class="sr-only">{{ contentLocales()[activeLocale] }}</span>
                                            </span>
                                        </label>
                                        <div class="mt-1.5">
                                            <component
                                                :is="resolveField(field.component)"
                                                :key="inputKey(field)"
                                                :model-value="fieldValue(field)"
                                                :field="field"
                                                mode="form"
                                                :form-values="values"
                                                :locale="activeLocale"
                                                :display-value="labels[field.attribute]"
                                                :input-id="`field-${inputKey(field)}`"
                                                :described-by="fieldErrors(field) ? `error-${inputKey(field)}` : field.help ? `help-${field.attribute}` : undefined"
                                                :invalid="Boolean(fieldErrors(field))"
                                                :errors="nestedErrors(field)"
                                                :record-id="recordId"
                                                @update:model-value="setFieldValue(field, $event)"
                                            />
                                        </div>
                                        <p v-if="fieldErrors(field)" :id="`error-${inputKey(field)}`" class="mt-1 text-sm text-danger">
                                            {{ fieldErrors(field)?.[0] }}
                                        </p>
                                        <p v-else-if="field.help" :id="`help-${field.attribute}`" class="mt-1 text-sm text-muted">{{ field.help }}</p>
                                    </div>
                                </template>
                            </FormLayout>
                        </div>
                    </div>
                </div>

                <div v-if="showsSavingOverlay" class="absolute inset-0 z-20 cursor-wait rounded-t-lg bg-surface/60" data-form-saving>
                    <!-- Centred in the fields, or in the screen while a long form scrolls. -->
                    <div class="sticky top-0 flex h-full max-h-screen items-center justify-center p-4">
                        <p role="status" class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium text-ink shadow-overlay">
                            <LoaderCircle class="size-4 text-accent motion-safe:animate-spin" aria-hidden="true" />
                            {{ t('saving_named', { name: resource.singular_label.toLowerCase() }) }}
                        </p>
                    </div>
                </div>
            </div>

            <component
                :is="formFooter"
                :resource="resource"
                :record-id="recordId ?? null"
                :saving="isSaving"
                :can-view="canViewRecord"
                :error-count="errorList.length"
                :after-save="afterSave"
                @cancel="leaveForm"
                @show-errors="showErrorPanel"
                @save-with="saveWith"
            />
        </form>
    </div>
</template>
