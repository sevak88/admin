<!-- The top of a record's page. It has the back link, the title, Edit as the main button, the first two custom actions (none on phones), and a "more" menu with the other actions, History, Duplicate and Delete. -->
<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { RouterLink } from 'vue-router';
import AppActions from '@/components/AppActions.vue';
import AppButton from '@/components/AppButton.vue';
import AppSlot from '@/components/AppSlot.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface Resource {
    uri_key: string;
    label: string;
    singular_label: string;
}

interface ActionDefinition {
    key: string;
    label: string;
    icon: string | null;
    confirm: string | null;
    destructive: boolean;
    url: string | null;
    new_tab: boolean;
    handler?: () => void;
}

interface DisplayedRecord {
    id: string | number;
    title: string;
    abilities: Record<string, boolean>;
    actions?: ActionDefinition[];
}

const props = defineProps<{
    resource: Resource;
    /** The record, or null while it loads. */
    record: DisplayedRecord | null;
}>();

/** action-done follows an action that may have changed the record, so the page reloads it. duplicate asks the page to copy the record, and history to open its history. */
const emit = defineEmits<{ delete: []; duplicate: []; history: []; 'action-done': [] }>();

/** Custom actions shown as buttons. The rest go in the menu, so the header stays one row. Phones show none. */
const VISIBLE_ACTION_COUNT = 2;

const phoneLayout = window.matchMedia('(max-width: 39.98rem)');
const isPhone = ref(phoneLayout.matches);
const onPhoneLayoutChange = (event: MediaQueryListEvent): void => {
    isPhone.value = event.matches;
};
phoneLayout.addEventListener('change', onPhoneLayoutChange);
onBeforeUnmount(() => phoneLayout.removeEventListener('change', onPhoneLayoutChange));

const visibleCount = computed(() => (isPhone.value ? 0 : VISIBLE_ACTION_COUNT));
const customActions = computed(() => props.record?.actions ?? []);
const visibleActions = computed(() => customActions.value.slice(0, visibleCount.value));

/**
 * The menu's items: the other custom actions, then History and Duplicate, then Delete, which the menu sets apart.
 */
const menuActions = computed((): ActionDefinition[] => {
    const abilities = props.record?.abilities ?? {};
    const item = (key: string, label: string, iconName: string, destructive: boolean, handler: () => void): ActionDefinition => ({
        key,
        label,
        icon: iconName,
        confirm: null,
        destructive,
        url: null,
        new_tab: false,
        handler,
    });

    return [
        ...customActions.value.slice(visibleCount.value),
        ...(abilities.audit ? [item('__history', t('audit_heading'), 'history', false, () => emit('history'))] : []),
        ...(abilities.duplicate ? [item('__duplicate', t('duplicate'), 'copy', false, () => emit('duplicate'))] : []),
        ...(abilities.delete ? [item('__delete', t('delete'), 'trash', true, () => emit('delete'))] : []),
    ];
});
</script>

<template>
    <div>
        <RouterLink :to="{ name: 'records.index', params: { resource: resource.uri_key } }" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink">
            <component :is="icon('arrow-left')" class="size-4" aria-hidden="true" />
            {{ t('back_to', { name: resource.label.toLowerCase() }) }}
        </RouterLink>

        <header v-if="record" class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight break-words">{{ record.title }}</h1>
            <div class="flex flex-wrap items-center gap-2">
                <AppSlot name="detail.actions" :resource="resource" :record="record" />
                <AppActions :actions="visibleActions" :uri-key="resource.uri_key" :record-id="record.id" borderless @done="$emit('action-done')" />
                <AppActions :actions="menuActions" :uri-key="resource.uri_key" :record-id="record.id" :record-title="record.title" layout="menu" trigger="button" borderless @done="$emit('action-done')" />
                <AppButton v-if="record.abilities.update" variant="primary" borderless :to="{ name: 'records.edit', params: { resource: resource.uri_key, id: record.id } }">
                    <component :is="icon('pencil')" class="size-4" aria-hidden="true" />
                    {{ t('edit') }}
                </AppButton>
            </div>
        </header>
    </div>
</template>
