<script setup lang="ts">
import { type Component, computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BladeView from '@/components/BladeView.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { currentRecordTitle, useResource } from '@/lib/state';
import { declaredProps, resolveView } from '@/lib/views';
import RecordDetailPage from '@/pages/RecordDetailPage.vue';
import RecordFormPage from '@/pages/RecordFormPage.vue';
import RecordHistoryPage from '@/pages/RecordHistoryPage.vue';
import RecordIndexPage from '@/pages/RecordIndexPage.vue';
import type { AdminRecord, ResourceScreenName } from '@/types';

/**
 * One of a resource's screens: the view Resource::views() names for it, or the admin's own page.
 *
 * A host's view never needs the page's data, so the screen's permission is checked here, or by the server for Blade.
 */
const props = defineProps<{ screen: ResourceScreenName }>();

const standardPages: Record<ResourceScreenName, Component> = {
    index: RecordIndexPage,
    create: RecordFormPage,
    show: RecordDetailPage,
    edit: RecordFormPage,
    history: RecordHistoryPage,
};

const route = useRoute();
const uriKey = computed(() => String(route.params.resource));
const recordId = computed(() => (route.params.id === undefined ? null : String(route.params.id)));
const resource = useResource(() => uriKey.value);
const view = computed(() => resource.value?.views?.[props.screen] ?? null);
const component = computed(() => (view.value?.type === 'vue' ? resolveView(view.value.name ?? '') : null));
/** A view is drawn anew for another record or screen, so it never keeps state from the last one. */
const viewKey = computed(() => `${uriKey.value}/${props.screen}/${recordId.value ?? ''}`);
/** Blade views read the address's query, such as a page number. */
const query = computed(() => (view.value?.type === 'blade' ? new URLSearchParams(route.fullPath.split('#')[0].split('?')[1] ?? '').toString() : ''));

const record = ref<AdminRecord | null>(null);
const html = ref<string | null>(null);
const loadError = ref<string | null>(null);
const isReady = ref(false);
/** Counts the view's `reload` events, so the standard page in its slot, which loads its own data, is drawn again too. */
const reloadCount = ref(0);
let loadNumber = 0;

const viewProps = computed(() =>
    component.value ? declaredProps(component.value, { resource: resource.value, record: record.value, recordId: recordId.value, screen: props.screen }) : {},
);

async function loadRecordForVue(): Promise<AdminRecord | null> {
    if (component.value === null) {
        throw new ApiError(t('view_not_built', { name: view.value?.name ?? '' }), 0);
    }

    if (recordId.value === null) {
        if (props.screen === 'create' && !resource.value?.abilities.create) {
            throw new ApiError(t('error_forbidden'), 403);
        }

        return null;
    }

    const loaded = await (props.screen === 'edit' ? api.editableRecord(uriKey.value, recordId.value) : api.record(uriKey.value, recordId.value));

    if (props.screen === 'history' && !loaded.abilities.audit) {
        throw new ApiError(t('error_forbidden'), 403);
    }

    return loaded;
}

/**
 * Only the latest load counts, as another page may open before an answer comes.
 */
async function load(): Promise<void> {
    loadNumber += 1;

    const number = loadNumber;

    if (view.value === null) {
        return;
    }

    try {
        const isBlade = view.value.type === 'blade';
        const rendered = isBlade ? await api.screenView(uriKey.value, recordId.value, props.screen, query.value) : null;
        const loaded = isBlade ? null : await loadRecordForVue();

        if (number !== loadNumber) {
            return;
        }

        html.value = rendered?.html ?? null;
        record.value = loaded;
        currentRecordTitle.value = rendered?.title ?? loaded?.title ?? null;
        loadError.value = null;
        isReady.value = true;
    } catch (error) {
        if (number === loadNumber) {
            loadError.value = (error as ApiError).message;
        }
    }
}

function reload(): void {
    reloadCount.value += 1;
    void load();
}

watch(
    [viewKey, query],
    ([key], previous) => {
        // A change of query only, such as the next page of a list, keeps the view on screen while it loads.
        if (view.value !== null && key !== previous?.[0]) {
            isReady.value = false;
            record.value = null;
            html.value = null;
            loadError.value = null;
            currentRecordTitle.value = null;
        }

        void load();
    },
    { immediate: true },
);
</script>

<template>
    <component :is="standardPages[screen]" v-if="!resource || !view" />
    <p v-else-if="loadError" role="alert" class="text-sm text-danger">{{ loadError }}</p>
    <p v-else-if="!isReady" role="status" class="text-sm text-muted">{{ t('loading_named', { name: resource.singular_label.toLowerCase() }) }}</p>
    <BladeView v-else-if="view.type === 'blade'" :key="viewKey" :html="html ?? ''" :uri-key="uriKey" :screen="screen" :record-id="recordId" />
    <component :is="component" v-else :key="`vue/${viewKey}`" v-bind="viewProps" @reload="reload">
        <component :is="standardPages[screen]" :key="reloadCount" />
    </component>
</template>
