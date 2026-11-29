<script setup lang="ts">
import { Eye, Pencil, Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { resolveField } from '@/fields/registry';
import { api, ApiError } from '@/lib/api';
import { displayedValue } from '@/lib/content';
import { t } from '@/lib/i18n';
import { useResource } from '@/lib/state';
import type { AdminRecord, FieldDefinition } from '@/types';

/**
 * The one related record of a parent, for a HasOne, MorphOne or HasOneThrough field on the detail page.
 *
 * It shows the related resource's detail fields, with View and Edit links, or
 * a Create button that starts the related form with the parent chosen.
 */
const props = defineProps<{
    field: FieldDefinition;
    parentUriKey: string;
    parentId: string;
    /** The parent's primary key, which a new related record's BelongsTo field starts with. */
    parentKey: unknown;
    parentTitle: string;
}>();

const relatedUriKey = computed(() => String(props.field.meta.resource ?? ''));
const related = useResource(() => relatedUriKey.value);
const inverseAttribute = computed(() => (typeof props.field.meta.inverse === 'string' ? props.field.meta.inverse : null));
/** The related detail fields, without the inverse BelongsTo, which is always this parent, and without panels of its own. */
const fields = computed(() =>
    (related.value?.fields ?? []).filter((field) => field.visibility.detail && field.meta.panel !== true && field.attribute !== inverseAttribute.value),
);

const record = ref<AdminRecord | null>(null);
/** True when the parent has a related record, even one this admin cannot see. */
const exists = ref(false);
const isLoading = ref(false);
const loadError = ref<string | null>(null);
const headingId = computed(() => `related-${props.field.attribute}`);

/** Create starts the related form with the parent chosen, so it is offered only when the inverse field exists. */
const canCreate = computed(() => !exists.value && related.value?.abilities.create === true && inverseAttribute.value !== null && props.parentKey !== null);
/** A MorphOne's inverse is a MorphTo field, which starts with the parent's type as well as its key. */
const inverseType = computed(() => (typeof props.field.meta.inverse_type === 'string' ? props.field.meta.inverse_type : null));
const createLink = computed(() => {
    const inverse = inverseAttribute.value;

    if (inverse === null) {
        return { name: 'records.create', params: { resource: relatedUriKey.value }, query: {} };
    }

    const fill = inverseType.value !== null
        ? { [`fill[${inverse}][type]`]: inverseType.value, [`fill[${inverse}][id]`]: String(props.parentKey) }
        : { [`fill[${inverse}]`]: String(props.parentKey) };

    return { name: 'records.create', params: { resource: relatedUriKey.value }, query: { ...fill, [`label[${inverse}]`]: props.parentTitle } };
});

let latestRequest = 0;

async function load(): Promise<void> {
    if (!related.value) {
        return;
    }

    const requestNumber = ++latestRequest;

    isLoading.value = true;

    try {
        const result = await api.relatedRecord(props.parentUriKey, props.parentId, props.field.attribute);

        if (requestNumber === latestRequest) {
            record.value = result.record;
            exists.value = result.exists;
            loadError.value = null;
        }
    } catch (error) {
        if (requestNumber === latestRequest) {
            loadError.value = (error as ApiError).message;
        }
    } finally {
        if (requestNumber === latestRequest) {
            isLoading.value = false;
        }
    }
}

const linkClasses = 'inline-flex flex-none items-center gap-1.5 rounded-md border border-transparent bg-surface px-3 py-1.5 text-sm font-medium whitespace-nowrap text-ink shadow-control hover:bg-raised';

watch(() => [props.parentUriKey, props.parentId, relatedUriKey.value, related.value !== undefined], load, { immediate: true });
</script>

<template>
    <section v-if="related" class="mt-5" :aria-labelledby="headingId" data-related-record>
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 :id="headingId" class="text-xs font-semibold tracking-wider text-muted uppercase">{{ field.label }}</h2>
            <div class="flex items-center gap-2">
                <template v-if="record">
                    <RouterLink v-if="record.abilities.view" :to="{ name: 'records.show', params: { resource: relatedUriKey, id: record.id } }" :class="linkClasses" :aria-label="t('view_record', { title: record.title })">
                        <Eye class="size-4" aria-hidden="true" />
                        {{ t('view') }}
                    </RouterLink>
                    <RouterLink v-if="record.abilities.update" :to="{ name: 'records.edit', params: { resource: relatedUriKey, id: record.id } }" :class="linkClasses" :aria-label="t('edit_record', { title: record.title })">
                        <Pencil class="size-4" aria-hidden="true" />
                        {{ t('edit') }}
                    </RouterLink>
                </template>
                <RouterLink v-else-if="canCreate" :to="createLink" :class="linkClasses" data-related-create>
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('create_named', { name: related.singular_label.toLowerCase() }) }}
                </RouterLink>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg bg-surface text-sm shadow-card">
            <p v-if="loadError" role="alert" class="px-5 py-4 text-danger">{{ loadError }}</p>
            <p v-else-if="isLoading && !record" class="px-5 py-4 text-muted" role="status">{{ t('loading_named', { name: related.singular_label.toLowerCase() }) }}</p>
            <dl v-else-if="record" class="divide-y divide-line-soft">
                <div v-for="relatedField in fields" :key="relatedField.attribute" class="grid gap-1 px-5 py-3.5 sm:grid-cols-[11rem_1fr] sm:gap-4">
                    <dt class="text-muted">{{ relatedField.label }}</dt>
                    <dd class="min-w-0 break-words">
                        <component
                            :is="resolveField(relatedField.component)"
                            :field="relatedField"
                            mode="detail"
                            :model-value="displayedValue(relatedField, record.fields[relatedField.attribute])"
                            :display-value="record.labels[relatedField.attribute]"
                        />
                    </dd>
                </div>
            </dl>
            <p v-else-if="exists" class="px-5 py-4 text-muted">{{ t('has_one_unavailable', { name: related.singular_label.toLowerCase() }) }}</p>
            <p v-else class="px-5 py-4 text-muted">{{ t('has_one_empty', { name: related.singular_label.toLowerCase() }) }}</p>
        </div>
    </section>
</template>
