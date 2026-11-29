<script setup lang="ts">
import { LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { asTranslations, contentLocales, isFilled } from '@/lib/content';
import { t } from '@/lib/i18n';
import type { AuditChange, AuditEntry, FieldDefinition, ResourceDefinition } from '@/types';

/**
 * A record's history from Resource::audit(), newest first, a page at a time. RecordHistoryPage shows it.
 *
 * Values are drawn by each field's own component in list mode, so they look as
 * they do on the list. A translatable field shows one row per language that changed.
 */
const props = withDefaults(
    defineProps<{
        resource: ResourceDefinition;
        recordId: string | number;
        /** Change it whenever the record may have changed, to reload the history from the first page. */
        refreshKey?: number;
    }>(),
    { refreshKey: 0 },
);

interface ChangeRow {
    key: string;
    label: string;
    locale: string | null;
    field: FieldDefinition | null;
    masked: boolean;
    old: unknown;
    new: unknown;
    oldLabel: unknown;
    newLabel: unknown;
}

const entries = ref<AuditEntry[]>([]);
const hasMore = ref(false);
const page = ref(1);
const isLoading = ref(false);
const loadError = ref<string | null>(null);

const dateFormat = computed(() => new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }));
const actionLabels = computed(() => {
    const labels: Record<string, string> = {};

    for (const action of [...(props.resource.actions ?? []), ...(props.resource.bulk_actions ?? [])]) {
        labels[action.key] = action.label;
    }

    return labels;
});

async function load(nextPage: number): Promise<void> {
    isLoading.value = true;
    loadError.value = null;

    try {
        const response = await api.auditHistory(props.resource.uri_key, props.recordId, nextPage);

        entries.value = nextPage === 1 ? response.entries : [...entries.value, ...response.entries];
        hasMore.value = response.hasMore;
        page.value = nextPage;
    } catch (error) {
        loadError.value = (error as ApiError).message;
    } finally {
        isLoading.value = false;
    }
}

function heading(entry: AuditEntry): string {
    const user = entry.user ?? t('audit_unknown_user');

    if (entry.event === 'action') {
        return t('audit_action', { user, action: actionLabels.value[entry.action ?? ''] ?? entry.action ?? '' });
    }

    if (entry.event === 'created' && entry.meta.duplicate_of !== undefined) {
        return t('audit_duplicated', { user });
    }

    return t(`audit_${entry.event}`, { user });
}

/**
 * Notes about how the change was made: from a list cell, for selected rows, or by an action that deleted the record.
 */
function notes(entry: AuditEntry): string[] {
    return [
        entry.meta.inline !== undefined ? t('audit_inline') : null,
        entry.meta.bulk === true ? t('audit_bulk') : null,
        entry.meta.deleted === true ? t('audit_action_deleted') : null,
        impersonatorNote(entry),
    ].filter((note): note is string => note !== null);
}

/**
 * The super admin who was logged in as the acting admin, when one was.
 */
function impersonatorNote(entry: AuditEntry): string | null {
    const impersonator = entry.meta.impersonator;

    return impersonator === undefined ? null : t('audit_impersonated', { name: impersonator.name ?? t('audit_unknown_user') });
}

function rows(entry: AuditEntry): ChangeRow[] {
    return Object.entries(entry.changes).flatMap(([attribute, change]: [string, AuditChange]): ChangeRow[] => {
        const field = props.resource.fields.find((candidate) => candidate.attribute === attribute) ?? null;
        const base = { label: change.label, field, masked: change.masked === true, oldLabel: change.old_label ?? null, newLabel: change.new_label ?? null };

        if (field?.translatable && !change.masked) {
            const before = asTranslations(change.old);
            const after = asTranslations(change.new);

            return [...new Set([...Object.keys(before), ...Object.keys(after)])]
                .filter((locale) => JSON.stringify(before[locale] ?? null) !== JSON.stringify(after[locale] ?? null))
                .map((locale) => ({ ...base, key: `${attribute}.${locale}`, locale, old: before[locale] ?? null, new: after[locale] ?? null }));
        }

        return [{ ...base, key: attribute, locale: null, old: change.old ?? null, new: change.new ?? null }];
    });
}

const formatDate = (value: string | null): string => (value ? dateFormat.value.format(new Date(value)) : '');

watch(() => [props.resource.uri_key, props.recordId, props.refreshKey], () => load(1), { immediate: true });
</script>

<template>
    <section class="mt-5" :aria-label="t('audit_heading')" data-audit-history>
        <div class="overflow-hidden rounded-lg bg-surface text-sm shadow-card">
            <p v-if="loadError" role="alert" class="px-5 py-4 text-danger">{{ loadError }}</p>
            <p v-else-if="isLoading && entries.length === 0" class="px-5 py-4 text-muted" role="status">{{ t('audit_loading') }}</p>
            <p v-else-if="entries.length === 0" class="px-5 py-4 text-muted">{{ t('audit_empty') }}</p>

            <ol v-else class="divide-y divide-line-soft">
                <li v-for="entry in entries" :key="entry.id" class="px-5 py-3.5">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <p class="font-medium text-ink">
                            {{ heading(entry) }}
                            <span v-for="note in notes(entry)" :key="note" class="ml-1.5 rounded bg-raised px-2 py-0.5 text-xs font-medium text-muted">{{ note }}</span>
                        </p>
                        <time class="text-xs text-muted" :datetime="entry.created_at ?? undefined">{{ formatDate(entry.created_at) }}</time>
                    </div>

                    <dl v-if="entry.meta.input?.length" class="mt-2 grid gap-1.5" data-audit-input>
                        <div v-for="(answer, index) in entry.meta.input" :key="index" class="grid gap-1 sm:grid-cols-[11rem_1fr] sm:gap-4">
                            <dt class="text-muted">{{ answer.label }}</dt>
                            <dd class="min-w-0 break-words whitespace-pre-line text-ink">{{ answer.value }}</dd>
                        </div>
                    </dl>

                    <dl v-if="rows(entry).length > 0" class="mt-2 grid gap-1.5">
                        <div v-for="row in rows(entry)" :key="row.key" class="grid gap-1 sm:grid-cols-[11rem_1fr] sm:gap-4">
                            <dt class="flex items-start gap-1.5 text-muted">
                                <span>{{ row.label }}</span>
                                <span v-if="row.locale" class="mt-px rounded bg-raised px-1.5 py-px text-xs font-medium uppercase">
                                    <span aria-hidden="true">{{ row.locale }}</span>
                                    <span class="sr-only">{{ contentLocales()[row.locale] ?? row.locale }}</span>
                                </span>
                            </dt>
                            <dd class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 break-words">
                                <template v-if="row.masked">
                                    <span class="text-muted">{{ t('audit_masked') }}</span>
                                </template>
                                <template v-else>
                                    <span class="min-w-0 text-muted line-through decoration-muted/60" data-audit-old>
                                        <span class="sr-only">{{ t('audit_from') }}</span>
                                        <component :is="resolveField(row.field.component)" v-if="row.field && isFilled(row.old)" :field="row.field" mode="index" :model-value="row.old" :display-value="row.oldLabel" />
                                        <template v-else-if="isFilled(row.old)">{{ typeof row.old === 'string' ? row.old : JSON.stringify(row.old) }}</template>
                                        <template v-else>{{ t('empty') }}</template>
                                    </span>
                                    <span class="text-muted" aria-hidden="true">→</span>
                                    <span class="min-w-0" data-audit-new>
                                        <span class="sr-only">{{ t('audit_to') }}</span>
                                        <component :is="resolveField(row.field.component)" v-if="row.field && isFilled(row.new)" :field="row.field" mode="index" :model-value="row.new" :display-value="row.newLabel" />
                                        <template v-else-if="isFilled(row.new)">{{ typeof row.new === 'string' ? row.new : JSON.stringify(row.new) }}</template>
                                        <template v-else>{{ t('empty') }}</template>
                                    </span>
                                </template>
                            </dd>
                        </div>
                    </dl>
                </li>
            </ol>

            <div v-if="hasMore" class="border-t border-line px-5 py-3">
                <button
                    type="button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-md px-2 py-1 text-sm font-medium text-accent hover:bg-accent-soft disabled:cursor-wait disabled:opacity-60"
                    :disabled="isLoading"
                    :aria-busy="isLoading"
                    @click="load(page + 1)"
                >
                    <LoaderCircle v-if="isLoading" class="size-4 animate-spin motion-reduce:animate-none" aria-hidden="true" />
                    {{ t('audit_load_more') }}
                </button>
            </div>
        </div>
    </section>
</template>
