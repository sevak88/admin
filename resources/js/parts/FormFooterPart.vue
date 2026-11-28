<!-- The bar below the create and edit forms. It has Save with its after-save menu, Cancel, View and the error count. -->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import AppButton from '@/components/AppButton.vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import AppSlot from '@/components/AppSlot.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface Resource {
    uri_key: string;
    label: string;
    singular_label: string;
}

type AfterSave = 'list' | 'view' | 'stay';

const props = withDefaults(
    defineProps<{
        resource: Resource;
        /** The record's route key on the edit form, or null on the create form. */
        recordId: string | number | null;
        saving: boolean;
        /** Whether the admin may open the record's page, which shows the View button on the edit form. */
        canView: boolean;
        errorCount: number;
        /** Where Save goes afterwards: back to the list, to the record's page, or stays on the form. */
        afterSave?: AfterSave;
    }>(),
    { afterSave: 'list' },
);

const emit = defineEmits<{ cancel: []; 'show-errors': []; 'save-with': [option: AfterSave] }>();

const OPTION_ICONS: Record<AfterSave, string> = { list: 'list', view: 'eye', stay: 'pencil' };

/** The record page is only offered on the edit form when it may be opened. A new record's page is checked after saving. */
const options = computed<AfterSave[]>(() => (props.recordId && !props.canView ? ['list', 'stay'] : ['list', 'view', 'stay']));
const current = computed<AfterSave>(() => (options.value.includes(props.afterSave) ? props.afterSave : 'list'));

const isMenuOpen = ref(false);
const menuButton = ref<HTMLButtonElement>();
const menu = ref<HTMLElement>();
const menuId = useId();

function menuItems(): HTMLElement[] {
    return Array.from(menu.value?.querySelectorAll<HTMLElement>('[role="menuitemradio"]') ?? []);
}

async function openMenu(): Promise<void> {
    isMenuOpen.value = true;
    document.addEventListener('pointerdown', onDocumentPointerdown);
    await nextTick();

    const items = menuItems();

    (items[options.value.indexOf(current.value)] ?? items[0])?.focus();
}

function closeMenu(returnFocus = true): void {
    if (!isMenuOpen.value) {
        return;
    }

    isMenuOpen.value = false;
    document.removeEventListener('pointerdown', onDocumentPointerdown);

    if (returnFocus) {
        menuButton.value?.focus();
    }
}

function toggleMenu(): void {
    if (isMenuOpen.value) {
        closeMenu();
    } else {
        void openMenu();
    }
}

function choose(option: AfterSave): void {
    closeMenu(false);
    emit('save-with', option);
}

function onDocumentPointerdown(event: PointerEvent): void {
    const target = event.target as Node;

    if (!menu.value?.contains(target) && !menuButton.value?.contains(target)) {
        closeMenu(false);
    }
}

/**
 * Arrow keys move between options, Home and End jump, Escape and Tab close the menu.
 */
function onMenuKeydown(event: KeyboardEvent): void {
    const items = menuItems();
    const index = items.indexOf(document.activeElement as HTMLElement);

    if (event.key === 'Escape') {
        event.preventDefault();
        closeMenu();
    } else if (event.key === 'Tab') {
        closeMenu(false);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        items[(index + step + items.length) % items.length]?.focus();
    } else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        items[event.key === 'Home' ? 0 : items.length - 1]?.focus();
    }
}

onBeforeUnmount(() => closeMenu(false));
</script>

<template>
    <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-2 rounded-b-lg border-t border-line bg-raised px-4 py-3 sm:px-6">
        <div class="relative inline-flex" data-form-save>
            <!-- A submit button, because the footer sits inside the form. It saves with the option shown on it. -->
            <AppButton variant="primary" type="submit" class="rounded-r-none" :disabled="saving" :aria-busy="saving" :data-after-save="current">
                <component :is="icon(saving ? 'loader' : recordId ? 'save' : 'plus')" class="size-4" :class="{ 'motion-safe:animate-spin': saving }" aria-hidden="true" />
                {{ t(`save_then_${current}`) }}
            </AppButton>
            <button
                ref="menuButton"
                type="button"
                class="inline-flex cursor-pointer items-center rounded-r-md border border-accent border-l-accent-ink/30 bg-accent px-2 text-accent-ink shadow-control transition-colors hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-wait disabled:opacity-60"
                aria-haspopup="menu"
                :aria-expanded="isMenuOpen"
                :aria-controls="isMenuOpen ? menuId : undefined"
                :aria-label="t('save_options')"
                :title="t('save_options')"
                :disabled="saving"
                data-form-save-options
                @click="toggleMenu"
            >
                <component :is="icon('chevron-down')" class="size-4" aria-hidden="true" />
            </button>
            <AppPopoverLayer v-slot="{ floating }" :open="isMenuOpen" level="menu">
                <div
                    v-if="isMenuOpen"
                    :id="menuId"
                    ref="menu"
                    role="menu"
                    :aria-label="t('save_options')"
                    class="min-w-56 rounded-lg bg-overlay p-1 text-sm text-ink shadow-overlay"
                    :class="floating ? 'w-full' : 'absolute bottom-full left-0 z-40 mb-1 max-w-[calc(100vw-2rem)]'"
                    @keydown="onMenuKeydown"
                >
                    <button
                        v-for="option in options"
                        :key="option"
                        type="button"
                        role="menuitemradio"
                        tabindex="-1"
                        :aria-checked="option === current"
                        class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2.5 py-1.5 text-left whitespace-nowrap hover:bg-overlay-hover focus-visible:bg-overlay-hover focus-visible:outline-none"
                        :data-after-save-option="option"
                        @click="choose(option)"
                    >
                        <component :is="icon(OPTION_ICONS[option])" class="size-4 flex-none text-muted" aria-hidden="true" />
                        <span class="flex-1">{{ t(`save_then_${option}`) }}</span>
                        <component :is="icon('check')" class="size-4 flex-none text-accent" :class="{ invisible: option !== current }" aria-hidden="true" />
                    </button>
                </div>
            </AppPopoverLayer>
        </div>
        <AppButton @click="$emit('cancel')">
            <component :is="icon('x')" class="size-4" aria-hidden="true" />
            {{ t('cancel') }}
        </AppButton>
        <AppButton v-if="recordId && canView" :to="{ name: 'records.show', params: { resource: resource.uri_key, id: recordId } }" data-form-view>
            <component :is="icon('eye')" class="size-4" aria-hidden="true" />
            {{ t('view') }}
        </AppButton>
        <AppSlot name="form.footer" :resource="resource" :record-id="recordId" />
        <button
            v-if="errorCount > 0"
            type="button"
            class="ml-auto inline-flex items-center gap-1.5 text-sm font-medium text-danger hover:underline"
            @click="$emit('show-errors')"
        >
            <component :is="icon('circle-alert')" class="size-4" aria-hidden="true" />
            {{ t('error_count', { count: errorCount }) }}
        </button>
    </div>
</template>
