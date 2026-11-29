<script setup lang="ts">
import { Ellipsis } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import ActionFormDialog from '@/components/ActionFormDialog.vue';
import AppButton from '@/components/AppButton.vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { showNotice } from '@/lib/state';
import { isPhoneLayout } from '@/lib/viewport';
import type { ActionDefinition, ActionResult } from '@/types';

/**
 * Custom action buttons from Resource::actions(), as a row of buttons or a "more" menu.
 *
 * It asks for confirmation, runs the action, and shows its result. It emits done
 * after a message, so the page can reload a record the action may have changed.
 */
const props = withDefaults(
    defineProps<{
        actions: ActionDefinition[];
        uriKey: string;
        /** The record the actions run on, or null for standalone actions. */
        recordId?: string | number | null;
        /** The record's title, for the menu button's accessible name. */
        recordTitle?: string | null;
        /** The selected records' keys, for bulk actions. Replaces `recordId`, and fills `:count` in confirmations. */
        recordIds?: (string | number)[] | null;
        layout?: 'buttons' | 'menu';
        /** The menu button's look: a bare icon for table rows, or bordered like the buttons beside it in a header. */
        trigger?: 'icon' | 'button';
        /** Drops the border of buttons, links and the `button` menu trigger, for headers whose controls stand off the page by surface and shadow alone. */
        borderless?: boolean;
    }>(),
    { recordId: null, recordTitle: null, recordIds: null, layout: 'buttons', trigger: 'icon' },
);

const emit = defineEmits<{ done: [action: ActionDefinition, result: ActionResult] }>();

const runningKey = ref<string | null>(null);
const pendingAction = ref<ActionDefinition | null>(null);
/** The action whose dialog is open, and what its last run answered. */
const formAction = ref<ActionDefinition | null>(null);
const formErrors = ref<Record<string, string[]>>({});
const formMessage = ref<string | null>(null);
const isMenuOpen = ref(false);
const menuButton = ref<HTMLButtonElement>();
const menu = ref<HTMLElement>();
const menuPosition = ref({ top: 0, right: 0 });
const menuId = useId();

const asksConfirmation = computed(() => props.actions.some((action) => action.confirm !== null));
/** The destructive items that end the menu are set apart, so Delete is never one slip away from Edit. */
const startsDestructiveGroup = (index: number): boolean =>
    index > 0 && !props.actions[index - 1].destructive && props.actions.slice(index).every((action) => action.destructive);
const borderClass = computed(() => (props.borderless ? 'border-transparent' : 'border-line'));
const linkClasses = computed(() => [
    'inline-flex items-center gap-1.5 rounded-md border bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-control transition-colors hover:bg-raised',
    borderClass.value,
]);

function choose(action: ActionDefinition): void {
    closeMenu(false);

    if (action.handler) {
        action.handler();

        return;
    }

    if (action.form) {
        formErrors.value = {};
        formMessage.value = null;
        formAction.value = action;

        return;
    }

    if (action.confirm !== null) {
        pendingAction.value = action;

        return;
    }

    run(action);
}

function openUrl(url: string): void {
    // A tab opened after a request may be blocked, so the page itself goes there instead.
    if (window.open(url, '_blank', 'noopener') === null) {
        window.location.assign(url);
    }
}

/** The question, with the number of selected records in place of `:count`. */
function questionOf(action: ActionDefinition | null): string | null {
    const question = action?.confirm ?? null;

    return props.recordIds !== null && question !== null ? question.replaceAll(':count', String(props.recordIds.length)) : question;
}

/**
 * Run the action, with the dialog's values when it has one. Its dialog stays open for errors, so nothing typed is lost.
 */
async function run(action: ActionDefinition, data?: Record<string, unknown>): Promise<void> {
    if (runningKey.value !== null) {
        return;
    }

    runningKey.value = action.key;
    formErrors.value = {};
    formMessage.value = null;

    try {
        const result = props.recordIds !== null ? await api.runBulkAction(props.uriKey, props.recordIds, action.key, data) : await api.runAction(props.uriKey, props.recordId, action.key, data);

        if (result.type === 'error' && data) {
            formMessage.value = result.message ?? t('error_server');

            return;
        }

        formAction.value = null;

        if (result.type === 'error') {
            showNotice(result.message ?? t('error_server'), 'error');

            return;
        }

        if (result.type === 'redirect' && result.url) {
            window.location.assign(result.url);
        } else if (result.type === 'open' && result.url) {
            openUrl(result.url);
        } else if (result.message) {
            showNotice(result.message);
        }

        emit('done', action, result);
    } catch (error) {
        const apiError = error as ApiError;

        if (data) {
            formErrors.value = apiError.errors;
            formMessage.value = apiError.status === 422 ? (apiError.errors.ids?.[0] ?? t('action_fix_fields')) : apiError.message;
        } else {
            showNotice(apiError.message, 'error');
        }
    } finally {
        runningKey.value = null;
        pendingAction.value = null;
    }
}

function confirmPending(): void {
    if (pendingAction.value) {
        run(pendingAction.value);
    }
}

/**
 * The menu is fixed to the viewport, so a scrolling table never clips it. It closes on scroll rather than following.
 */
function placeMenu(): void {
    const bounds = menuButton.value?.getBoundingClientRect();

    if (bounds) {
        menuPosition.value = { top: bounds.bottom + 4, right: Math.max(8, window.innerWidth - bounds.right) };
    }
}

function menuItems(): HTMLElement[] {
    return Array.from(menu.value?.querySelectorAll<HTMLElement>('[role="menuitem"]') ?? []);
}

async function openMenu(): Promise<void> {
    placeMenu();
    isMenuOpen.value = true;
    document.addEventListener('pointerdown', onDocumentPointerdown);
    window.addEventListener('scroll', onViewportChange, { capture: true, passive: true });
    window.addEventListener('resize', onViewportChange);
    await nextTick();

    const items = menuItems();
    const bounds = menu.value?.getBoundingClientRect();

    // Open upwards when the menu would leave the bottom of the screen. Below `sm` the layer places it.
    if (!isPhoneLayout.value && bounds && bounds.bottom > window.innerHeight - 8 && menuButton.value) {
        menuPosition.value = { ...menuPosition.value, top: Math.max(8, menuButton.value.getBoundingClientRect().top - bounds.height - 4) };
    }

    items[0]?.focus();
}

function closeMenu(returnFocus = true): void {
    if (!isMenuOpen.value) {
        return;
    }

    isMenuOpen.value = false;
    document.removeEventListener('pointerdown', onDocumentPointerdown);
    window.removeEventListener('scroll', onViewportChange, { capture: true });
    window.removeEventListener('resize', onViewportChange);

    if (returnFocus) {
        menuButton.value?.focus();
    }
}

function toggleMenu(): void {
    if (isMenuOpen.value) {
        closeMenu();
    } else {
        openMenu();
    }
}

function onDocumentPointerdown(event: PointerEvent): void {
    const target = event.target as Node;

    if (!menu.value?.contains(target) && !menuButton.value?.contains(target)) {
        closeMenu(false);
    }
}

function onViewportChange(event: Event): void {
    if (event.type === 'scroll' && menu.value?.contains(event.target as Node)) {
        return;
    }

    closeMenu(false);
}

/**
 * Arrow keys move between items, Home and End jump, Escape and Tab close the menu.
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
    <div v-if="actions.length > 0" class="contents">
        <template v-if="layout === 'buttons'">
            <template v-for="action in actions" :key="action.key">
                <a v-if="action.url" :href="action.url" :target="action.new_tab ? '_blank' : undefined" :rel="action.new_tab ? 'noopener' : undefined" :class="linkClasses">
                    <component :is="icon(action.icon ?? 'arrow-right')" class="size-4" aria-hidden="true" />
                    {{ action.label }}
                </a>
                <AppButton
                    v-else
                    :variant="action.destructive ? 'danger' : 'secondary'"
                    :borderless="borderless"
                    :disabled="runningKey !== null"
                    :aria-busy="runningKey === action.key"
                    @click="choose(action)"
                >
                    <component :is="icon(action.icon ?? 'play')" class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': runningKey === action.key }" aria-hidden="true" />
                    {{ action.label }}
                </AppButton>
            </template>
        </template>

        <template v-else>
            <button
                ref="menuButton"
                type="button"
                class="inline-flex cursor-pointer rounded-md disabled:cursor-wait disabled:opacity-60"
                :class="[
                    trigger === 'button' ? ['border bg-surface p-2 text-ink shadow-control transition-colors hover:bg-raised', borderClass] : 'p-1.5 text-muted hover:bg-line hover:text-ink',
                    { 'bg-line text-ink': isMenuOpen && trigger === 'icon', 'bg-raised text-ink': isMenuOpen && trigger === 'button' },
                ]"
                aria-haspopup="menu"
                :aria-expanded="isMenuOpen"
                :aria-controls="isMenuOpen ? menuId : undefined"
                :aria-label="recordTitle ? t('more_actions', { title: recordTitle }) : t('more_actions_short')"
                :title="t('more_actions_short')"
                :disabled="runningKey !== null"
                @click="toggleMenu"
            >
                <Ellipsis class="size-4" :class="{ 'animate-pulse motion-reduce:animate-none': runningKey !== null }" aria-hidden="true" />
            </button>
            <AppPopoverLayer v-slot="{ floating }" :open="isMenuOpen" :anchor="menuButton" level="menu" teleport="always">
                <div
                    v-if="isMenuOpen"
                    :id="menuId"
                    ref="menu"
                    role="menu"
                    class="max-h-72 min-w-44 overflow-y-auto rounded-lg bg-overlay p-1 text-sm text-ink shadow-overlay"
                    :class="floating ? 'w-full' : 'fixed z-40 max-w-[calc(100vw-1rem)]'"
                    :style="floating ? undefined : { top: `${menuPosition.top}px`, right: `${menuPosition.right}px` }"
                    data-action-menu
                    @keydown="onMenuKeydown"
                >
                    <template v-for="(action, index) in actions" :key="action.key">
                        <div v-if="startsDestructiveGroup(index)" role="separator" class="-mx-1 my-1 h-px bg-line" />
                        <a
                            v-if="action.url"
                            role="menuitem"
                            tabindex="-1"
                            :href="action.url"
                            :target="action.new_tab ? '_blank' : undefined"
                            :rel="action.new_tab ? 'noopener' : undefined"
                            class="flex w-full items-center gap-2 rounded-md px-2.5 py-1.5 text-left whitespace-nowrap hover:bg-overlay-hover focus-visible:bg-overlay-hover focus-visible:outline-none"
                            @click="closeMenu(false)"
                        >
                            <component :is="icon(action.icon ?? 'arrow-right')" class="size-4 flex-none text-muted" aria-hidden="true" />
                            {{ action.label }}
                        </a>
                        <button
                            v-else
                            type="button"
                            role="menuitem"
                            tabindex="-1"
                            class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2.5 py-1.5 text-left whitespace-nowrap focus-visible:outline-none"
                            :class="action.destructive ? 'text-danger hover:bg-danger-soft focus-visible:bg-danger-soft' : 'hover:bg-overlay-hover focus-visible:bg-overlay-hover'"
                            @click="choose(action)"
                        >
                            <component :is="icon(action.icon ?? 'play')" class="size-4 flex-none" :class="action.destructive ? '' : 'text-muted'" aria-hidden="true" />
                            {{ action.label }}
                        </button>
                    </template>
                </div>
            </AppPopoverLayer>
        </template>

        <p v-if="runningKey !== null" class="sr-only" role="status">
            {{ t('action_running', { action: actions.find((action) => action.key === runningKey)?.label ?? '' }) }}
        </p>

        <ConfirmDialog
            v-if="asksConfirmation"
            :open="pendingAction !== null"
            :title="t('action_confirm_heading', { action: pendingAction?.label ?? '' })"
            :confirm-label="pendingAction?.label ?? ''"
            :tone="pendingAction?.destructive ? 'danger' : 'neutral'"
            :busy="runningKey !== null"
            @cancel="pendingAction = null"
            @confirm="confirmPending"
        >
            {{ questionOf(pendingAction) }}
        </ConfirmDialog>

        <ActionFormDialog
            v-if="formAction !== null"
            :key="formAction.key"
            :action="formAction"
            :uri-key="uriKey"
            :record-id="recordId"
            :record-ids="recordIds"
            :description="questionOf(formAction)"
            :busy="runningKey !== null"
            :errors="formErrors"
            :message="formMessage"
            @submit="run(formAction, $event)"
            @cancel="formAction = null"
        />
    </div>
</template>
