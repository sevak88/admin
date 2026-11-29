<script setup lang="ts">
import { ArchiveRestore, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppButton from '@/components/AppButton.vue';
import AppSlot from '@/components/AppSlot.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ContentLocaleSwitcher from '@/components/ContentLocaleSwitcher.vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { asTranslations, contentLocales, currentContentLocale, displayedValue } from '@/lib/content';
import { useDuplicate } from '@/lib/duplicate';
import { t } from '@/lib/i18n';
import { layoutFields, layoutNodes } from '@/lib/layout';
import { resolvePart } from '@/lib/parts';
import { currentRecordTitle, showNotice, useResource } from '@/lib/state';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import DetailHeaderPart from '@/parts/DetailHeaderPart.vue';
import type { AdminRecord, FieldDefinition } from '@/types';

const route = useRoute();
const router = useRouter();
const uriKey = computed(() => String(route.params.resource));
const recordId = computed(() => String(route.params.id));
const resource = useResource(() => uriKey.value);

const record = ref<AdminRecord | null>(null);
const loadError = ref<string | null>(null);
const isConfirmingDelete = ref(false);
const detailHeader = resolvePart('detail-header', DetailHeaderPart);
const isDeleting = ref(false);
const isConfirmingForceDelete = ref(false);
const isRestoring = ref(false);
const deletedOn = computed(() =>
    record.value?.deleted_at ? new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(record.value.deleted_at)) : '',
);
const duplicating = useDuplicate(resource);
const { pendingRecord: recordToDuplicate, isDuplicating } = duplicating;

/** Fields hidden for this record by their `showWhen()` condition are left out, as the server sends no value for them. */
const visibleFields = computed(
    () => resource.value?.fields.filter((field) => field.visibility.detail && !(record.value?.hidden ?? []).includes(field.attribute)) ?? [],
);
/** Fields with `meta.panel`, such as HasMany, get their own full-width section after the others. */
const panelFields = computed(() => visibleFields.value.filter((field) => field.meta.panel === true));
const fields = computed(() => visibleFields.value.filter((field) => field.meta.panel !== true));
interface DetailBlock {
    key: string;
    /** The tab's label, on its first block. */
    tabLabel: string | null;
    /** A Section's own label and description. */
    label: string | null;
    description: string | null;
    fields: FieldDefinition[];
}

/**
 * Each run of fields is a block, and so is each Section. Columns, headings and notes are for the form only.
 * The server already left out hidden fields, so conditions are not tested again.
 */
function blocksOf(key: string, tabLabel: string | null, tab: string | null | undefined): DetailBlock[] {
    const blocks: DetailBlock[] = [];
    let isRunning = false;

    for (const node of resource.value ? layoutNodes(resource.value, fields.value, () => true, tab) : []) {
        const isSection = node.type === 'section';
        const nodeFields = layoutFields([node]);

        if (nodeFields.length === 0) {
            continue;
        }

        if (isSection || !isRunning) {
            blocks.push({ key: `${key}-${blocks.length}`, tabLabel: null, label: isSection ? node.label : null, description: isSection ? node.description : null, fields: [] });
        }

        blocks[blocks.length - 1].fields.push(...nodeFields);
        isRunning = !isSection;
    }

    if (blocks.length > 0) {
        blocks[0].tabLabel = tabLabel;
    }

    return blocks;
}

/**
 * Tabs become headed groups, so nothing is hidden while reading. Without tabs and sections there is one block with no heading.
 */
const blocks = computed<DetailBlock[]>(() => {
    const tabs = resource.value?.tabs ?? [];

    if (tabs.length === 0) {
        const all = blocksOf('all', null, undefined);

        return all.length > 0 ? all : [{ key: 'all', tabLabel: null, label: null, description: null, fields: [] }];
    }

    return [...blocksOf('__general', t('general_tab'), null), ...tabs.flatMap((tab) => blocksOf(tab.key, tab.label, tab.key))];
});
/** Translatable fields show one language at a time, chosen like on the form. The choice is kept between records. */
const showsLanguages = computed(() => Object.keys(contentLocales()).length > 1 && fields.value.some((field) => field.translatable));
const activeLocale = ref(currentContentLocale());

async function loadRecord(): Promise<void> {
    record.value = null;
    currentRecordTitle.value = null;
    loadError.value = null;
    await refreshRecord();
}

/**
 * Load the record without clearing the page first, such as after an action changed it.
 */
async function refreshRecord(): Promise<void> {
    try {
        record.value = await api.record(uriKey.value, recordId.value);
        currentRecordTitle.value = record.value.title;
    } catch (error) {
        loadError.value = (error as ApiError).message;
    }
}

/**
 * The header's History item, which the part emits because parts do not route.
 */
function openHistory(): void {
    router.push({ name: 'records.history', params: { resource: uriKey.value, id: recordId.value } });
}

async function deleteRecord(): Promise<void> {
    isDeleting.value = true;

    try {
        await api.deleteRecord(uriKey.value, recordId.value);
        showNotice(t('deleted', { title: record.value?.title ?? '' }));
        await router.push({ name: 'records.index', params: { resource: uriKey.value } });
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDeleting.value = false;
        isConfirmingDelete.value = false;
    }
}

/**
 * Bring the soft deleted record back. The page stays, and now offers editing again.
 */
async function restoreRecord(): Promise<void> {
    isRestoring.value = true;

    try {
        const restored = await api.restoreRecord(uriKey.value, recordId.value);
        record.value = restored.record;
        showNotice(restored.message);
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isRestoring.value = false;
    }
}

async function forceDeleteRecord(): Promise<void> {
    isDeleting.value = true;

    try {
        await api.forceDeleteRecord(uriKey.value, recordId.value);
        showNotice(t('force_deleted', { title: record.value?.title ?? '' }));
        await router.push({ name: 'records.index', params: { resource: uriKey.value } });
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
    } finally {
        isDeleting.value = false;
        isConfirmingForceDelete.value = false;
    }
}

watch([uriKey, recordId], loadRecord, { immediate: true });
</script>

<template>
    <NotFoundPage v-if="!resource" />
    <div v-else>
        <component :is="detailHeader" :resource="resource" :record="record" @delete="isConfirmingDelete = true" @duplicate="record && duplicating.start(record)" @history="openHistory" @action-done="refreshRecord" />

        <p v-if="loadError" role="alert" class="mt-4 text-sm text-danger">{{ loadError }}</p>
        <p v-else-if="!record" class="mt-4 text-sm text-muted">{{ t('loading_named', { name: resource.singular_label.toLowerCase() }) }}</p>

        <template v-else>
            <div v-if="record.trashed" role="status" class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-sm">
                <p class="text-ink">{{ t('trashed_notice', { name: resource.singular_label.toLowerCase(), date: deletedOn }) }}</p>
                <div class="flex flex-wrap gap-2">
                    <AppButton v-if="record.abilities.restore" borderless :disabled="isRestoring" @click="restoreRecord">
                        <ArchiveRestore class="size-4" aria-hidden="true" />
                        {{ t('restore') }}
                    </AppButton>
                    <AppButton v-if="record.abilities.force_delete" variant="danger" borderless @click="isConfirmingForceDelete = true">
                        <Trash2 class="size-4" aria-hidden="true" />
                        {{ t('force_delete') }}
                    </AppButton>
                </div>
            </div>

            <div v-if="showsLanguages" class="mt-5 flex items-center justify-end gap-3">
                <span id="detail-content-language" class="text-sm text-muted">{{ t('content_language') }}</span>
                <ContentLocaleSwitcher v-model="activeLocale" labelledby="detail-content-language" />
            </div>

            <section v-for="block in blocks" :key="block.key" class="mt-5" :aria-labelledby="block.label ? `section-${block.key}` : block.tabLabel ? `section-tab-${block.key}` : undefined">
                <h2 v-if="block.tabLabel" :id="`section-tab-${block.key}`" class="mb-2 text-xs font-semibold tracking-wider text-muted uppercase">{{ block.tabLabel }}</h2>
                <component :is="(resource.tabs ?? []).length > 0 ? 'h3' : 'h2'" v-if="block.label" :id="`section-${block.key}`" class="text-sm font-semibold" :class="block.description ? 'mb-0.5' : 'mb-2'">
                    {{ block.label }}
                </component>
                <p v-if="block.description" class="mb-2 text-sm text-muted">{{ block.description }}</p>
                <dl class="divide-y divide-line-soft overflow-hidden rounded-lg bg-surface text-sm shadow-card">
                    <div v-for="field in block.fields" :key="field.attribute" class="grid gap-1 px-5 py-3.5 sm:grid-cols-[11rem_1fr] sm:gap-4">
                        <dt class="flex items-start gap-1.5 text-muted">
                            <span>{{ field.label }}</span>
                            <span v-if="field.translatable && showsLanguages" class="mt-px rounded bg-raised px-1.5 py-px text-xs font-medium uppercase">
                                <span aria-hidden="true">{{ activeLocale }}</span>
                                <span class="sr-only">{{ contentLocales()[activeLocale] }}</span>
                            </span>
                        </dt>
                        <dd class="min-w-0 break-words">
                            <component
                                :is="resolveField(field.component)"
                                v-if="field.translatable && showsLanguages"
                                :key="`${field.attribute}.${activeLocale}`"
                                :field="field"
                                mode="detail"
                                :model-value="asTranslations(record.fields[field.attribute])[activeLocale] ?? null"
                            />
                            <component
                                :is="resolveField(field.component)"
                                v-else
                                :field="field"
                                mode="detail"
                                :model-value="displayedValue(field, record.fields[field.attribute])"
                                :display-value="record.labels[field.attribute]"
                            />
                        </dd>
                    </div>
                </dl>
            </section>

            <component
                :is="resolveField(field.component)"
                v-for="field in panelFields"
                :key="field.attribute"
                :field="field"
                mode="detail"
                :model-value="record.fields[field.attribute]"
                :display-value="record.labels[field.attribute]"
            />

            <AppSlot name="detail.after-fields" :resource="resource" :record="record" />

            <ConfirmDialog
                :open="isConfirmingDelete"
                :title="t('delete_heading', { name: resource.singular_label.toLowerCase() })"
                :confirm-label="t('delete')"
                :busy="isDeleting"
                @cancel="isConfirmingDelete = false"
                @confirm="deleteRecord"
            >
                {{ t(resource.soft_deletes ? 'delete_body_restorable' : 'delete_body', { title: record.title }) }}
            </ConfirmDialog>

            <ConfirmDialog
                :open="isConfirmingForceDelete"
                :title="t('force_delete_heading', { name: resource.singular_label.toLowerCase() })"
                :confirm-label="t('force_delete')"
                :busy="isDeleting"
                @cancel="isConfirmingForceDelete = false"
                @confirm="forceDeleteRecord"
            >
                {{ t('force_delete_body', { title: record.title }) }}
            </ConfirmDialog>

            <ConfirmDialog
                v-if="resource.duplicate?.confirm"
                :open="recordToDuplicate !== null"
                :title="duplicating.confirmHeading(recordToDuplicate)"
                :confirm-label="t('duplicate')"
                tone="neutral"
                :busy="isDuplicating"
                @cancel="duplicating.cancel()"
                @confirm="duplicating.confirm()"
            >
                {{ resource.duplicate.confirm }}
            </ConfirmDialog>
        </template>
    </div>
</template>
