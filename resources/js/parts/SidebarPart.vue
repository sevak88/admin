<!-- The sidebar, with the app name, the resource menu with its groups, and the user and Log out at the bottom. From the md breakpoint, collapsed shows icons only, with a tooltip naming each one and a flyout listing each group. -->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import AppSlot from '@/components/AppSlot.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface SidebarGroup {
    key: string;
    label: string;
    icon: string;
    /** Closed until an admin opens it. */
    collapsed: boolean;
}

interface SidebarItem {
    key: string;
    label: string;
    icon: string;
    to: string | Record<string, unknown>;
    active: boolean;
    /** The group the item is listed under, or null outside every group. */
    group?: SidebarGroup | null;
}

type SidebarEntry = { type: 'item'; item: SidebarItem } | { type: 'group'; group: SidebarGroup; items: SidebarItem[]; active: boolean };

const props = defineProps<{
    appName: string;
    /** The admin.brand logo for the light theme. Without one, the package's own logo is shown. */
    logoUrl?: string | null;
    /** The admin.brand logo for the dark theme. Both are printed when they differ, and CSS shows the one for the theme. */
    darkLogoUrl?: string | null;
    items: SidebarItem[];
    /** The logged-in admin's name, shown at the bottom with Log out. Without it, the user block is hidden. */
    userName?: string | null;
    /** The account page, which the user's name links to, or null when it is off. */
    accountTo?: string | Record<string, unknown> | null;
    logoutUrl?: string | null;
    csrfToken?: string | null;
    /** Icons only, from the md breakpoint. The drawer below it always shows the full sidebar. */
    collapsed?: boolean;
}>();

const userInitial = computed(() => (props.userName ?? '').charAt(0).toUpperCase());

/**
 * The name of a collapsed sidebar's icon, shown beside it on hover and keyboard focus.
 * It is teleported to the body, because the sidebar clips its overflow.
 */
const tooltip = ref<{ label: string; top: number; left: number } | null>(null);
const desktopLayout = window.matchMedia('(min-width: 48rem)');
const isDesktop = ref(desktopLayout.matches);
const root = ref<HTMLElement>();

/** Icons only: groups open a flyout instead of opening in place. */
const isIconOnly = computed(() => Boolean(props.collapsed) && isDesktop.value);

/**
 * The items with each group's items gathered in its place, the first time the group appears.
 */
const entries = computed<SidebarEntry[]>(() => {
    const list: SidebarEntry[] = [];

    for (const item of props.items) {
        const group = item.group ?? null;

        if (group === null) {
            list.push({ type: 'item', item });
            continue;
        }

        const existing = list.find((entry) => entry.type === 'group' && entry.group.key === group.key);

        if (existing?.type === 'group') {
            existing.items.push(item);
            existing.active ||= item.active;
        } else {
            list.push({ type: 'group', group, items: [item], active: item.active });
        }
    }

    return list;
});

const groupsStorageKey = 'admin-sidebar-groups';

/**
 * Which groups this browser opened or closed, by key. Storage can be unavailable, such as in a private window.
 */
function rememberedGroups(): Record<string, boolean> {
    try {
        const stored: unknown = JSON.parse(window.localStorage.getItem(groupsStorageKey) ?? '{}');

        return typeof stored === 'object' && stored !== null && !Array.isArray(stored) ? (stored as Record<string, boolean>) : {};
    } catch {
        return {};
    }
}

const openGroups = ref<Record<string, boolean>>(rememberedGroups());

function isGroupOpen(group: SidebarGroup): boolean {
    return openGroups.value[group.key] ?? !group.collapsed;
}

function toggleGroup(group: SidebarGroup): void {
    openGroups.value = { ...openGroups.value, [group.key]: !isGroupOpen(group) };

    try {
        window.localStorage.setItem(groupsStorageKey, JSON.stringify(openGroups.value));
    } catch {
        // The choice still applies until the page reloads.
    }
}

const activeGroup = computed(() => {
    const entry = entries.value.find((candidate) => candidate.type === 'group' && candidate.active);

    return entry?.type === 'group' ? entry.group : null;
});
const activeGroupKey = computed(() => activeGroup.value?.key ?? null);

// The group holding the current page opens, so its link is never hidden. It is not remembered, so it can still be closed.
watch(
    activeGroupKey,
    (key) => {
        if (key !== null && activeGroup.value && !isGroupOpen(activeGroup.value)) {
            openGroups.value = { ...openGroups.value, [key]: true };
        }
    },
    { immediate: true },
);

function groupListId(group: SidebarGroup): string {
    return `admin-sidebar-group-${group.key}`;
}

/**
 * A group's items beside the collapsed sidebar, teleported to the body because the sidebar clips its overflow.
 */
const flyout = ref<{ key: string; top: number; left: number } | null>(null);
const flyoutPanel = ref<HTMLElement>();
let flyoutButton: HTMLElement | null = null;
const flyoutEntry = computed(() => {
    const entry = entries.value.find((candidate) => candidate.type === 'group' && candidate.group.key === flyout.value?.key);

    return entry?.type === 'group' ? entry : null;
});

function onGroupClick(event: MouseEvent, group: SidebarGroup): void {
    if (!isIconOnly.value) {
        toggleGroup(group);

        return;
    }

    if (flyout.value?.key === group.key) {
        closeFlyout(true);

        return;
    }

    openFlyout(event.currentTarget as HTMLElement, group);
}

async function openFlyout(button: HTMLElement, group: SidebarGroup): Promise<void> {
    hideTooltip();
    flyoutButton = button;
    const rect = button.getBoundingClientRect();
    const sidebarEdge = root.value?.getBoundingClientRect().right ?? rect.right;
    flyout.value = { key: group.key, top: rect.top, left: Math.max(rect.right, sidebarEdge) + 10 };

    await nextTick();

    // Keep the panel on the screen when the group is near the bottom.
    const height = flyoutPanel.value?.offsetHeight ?? 0;

    if (flyout.value && flyout.value.top + height > window.innerHeight - 8) {
        flyout.value = { ...flyout.value, top: Math.max(8, window.innerHeight - height - 8) };
    }

    flyoutLinks()[0]?.focus();
}

function closeFlyout(returnFocus = false): void {
    if (flyout.value === null) {
        return;
    }

    flyout.value = null;

    if (returnFocus) {
        flyoutButton?.focus();
    }
}

function flyoutLinks(): HTMLElement[] {
    return Array.from(flyoutPanel.value?.querySelectorAll<HTMLElement>('a[href]') ?? []);
}

/**
 * Up and Down move between the flyout's links, and Home and End go to the first and last.
 */
function moveInFlyout(event: KeyboardEvent): void {
    const links = flyoutLinks();
    const current = links.indexOf(document.activeElement as HTMLElement);
    const targets: Record<string, number> = { ArrowDown: current + 1, ArrowUp: current - 1, Home: 0, End: links.length - 1 };

    if (!(event.key in targets) || links.length === 0) {
        return;
    }

    event.preventDefault();
    links[(targets[event.key] + links.length) % links.length]?.focus();
}

function closeFlyoutOnFocusOut(event: FocusEvent): void {
    const next = event.relatedTarget as Node | null;

    if (next === null || (!flyoutPanel.value?.contains(next) && next !== flyoutButton)) {
        closeFlyout();
    }
}

function closeFlyoutOnPointer(event: PointerEvent): void {
    const target = event.target as Node;

    if (flyout.value && !flyoutPanel.value?.contains(target) && !flyoutButton?.contains(target)) {
        closeFlyout();
    }
}

function closeFlyoutOnScroll(event: Event): void {
    if (!flyoutPanel.value?.contains(event.target as Node)) {
        closeFlyout();
    }
}

function closeFlyoutOnResize(): void {
    closeFlyout();
}

function followDesktopLayout(): void {
    isDesktop.value = desktopLayout.matches;
}

function showTooltip(event: Event, label: string): void {
    if (!props.collapsed || !desktopLayout.matches) {
        return;
    }

    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const sidebarEdge = root.value?.getBoundingClientRect().right ?? rect.right;
    tooltip.value = { label, top: rect.top + rect.height / 2, left: Math.max(rect.right, sidebarEdge) + 10 };
}

function hideTooltip(): void {
    tooltip.value = null;
}

function hideTooltipOnEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        hideTooltip();
        closeFlyout(true);
    }
}

watch(isIconOnly, () => {
    hideTooltip();
    closeFlyout();
});

onMounted(() => {
    document.addEventListener('keydown', hideTooltipOnEscape);
    document.addEventListener('scroll', hideTooltip, true);
    document.addEventListener('scroll', closeFlyoutOnScroll, true);
    document.addEventListener('pointerdown', closeFlyoutOnPointer, true);
    window.addEventListener('resize', closeFlyoutOnResize);
    desktopLayout.addEventListener('change', followDesktopLayout);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', hideTooltipOnEscape);
    document.removeEventListener('scroll', hideTooltip, true);
    document.removeEventListener('scroll', closeFlyoutOnScroll, true);
    document.removeEventListener('pointerdown', closeFlyoutOnPointer, true);
    window.removeEventListener('resize', closeFlyoutOnResize);
    desktopLayout.removeEventListener('change', followDesktopLayout);
});
</script>

<template>
    <div ref="root" class="flex min-h-full flex-col">
        <div class="flex items-center justify-between px-4 py-4">
            <RouterLink
                to="/"
                class="flex min-w-0 items-center gap-2.5 font-semibold text-sidebar-strong"
                @mouseenter="showTooltip($event, appName)"
                @mouseleave="hideTooltip"
                @focus="showTooltip($event, appName)"
                @blur="hideTooltip"
                @click="hideTooltip"
            >
                <!-- The sidebar is dark in both themes, so it always shows the dark theme's logo. -->
                <img
                    v-if="logoUrl || darkLogoUrl"
                    :src="darkLogoUrl || logoUrl || undefined"
                    alt=""
                    class="h-8 w-auto max-w-32 flex-none object-contain object-left"
                    :class="{ 'md:max-w-8': collapsed }"
                />
                <!-- The package's own logo, also drawn in the guest brand view. The accent is lightened, because a dark brand colour would be lost on the navy. -->
                <svg v-else viewBox="0 0 40 40" class="size-8 flex-none p-0.5" data-admin-default-logo aria-hidden="true">
                    <path class="fill-current" d="M3.5 0h6a3.5 3.5 0 0 1 3.5 3.5v33a3.5 3.5 0 0 1 -3.5 3.5h-6a3.5 3.5 0 0 1 -3.5 -3.5v-33a3.5 3.5 0 0 1 3.5 -3.5zM20.5 26h16a3.5 3.5 0 0 1 3.5 3.5v7a3.5 3.5 0 0 1 -3.5 3.5h-16a3.5 3.5 0 0 1 -3.5 -3.5v-7a3.5 3.5 0 0 1 3.5 -3.5z" />
                    <rect class="fill-[color-mix(in_srgb,var(--admin-accent)_75%,white)]" x="17" width="23" height="22" rx="3.5" />
                </svg>
                <span class="truncate" :class="{ 'md:sr-only': collapsed }">{{ appName }}</span>
            </RouterLink>
            <!-- The drawer's close button, shown below the md breakpoint. Keep it in a replaced sidebar. -->
            <slot name="close" />
        </div>
        <AppSlot name="sidebar.before-nav" />
        <nav class="flex flex-col gap-0.5 px-3 pb-4">
            <template v-for="entry in entries" :key="entry.type === 'item' ? entry.item.key : `group:${entry.group.key}`">
                <RouterLink
                    v-if="entry.type === 'item'"
                    :to="entry.item.to"
                    class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                    :class="{ 'bg-sidebar-active font-medium text-sidebar-strong': entry.item.active, 'md:justify-center': collapsed }"
                    :aria-current="entry.item.active ? 'page' : undefined"
                    @mouseenter="showTooltip($event, entry.item.label)"
                    @mouseleave="hideTooltip"
                    @focus="showTooltip($event, entry.item.label)"
                    @blur="hideTooltip"
                    @click="hideTooltip"
                >
                    <component :is="icon(entry.item.icon)" class="size-4 flex-none" aria-hidden="true" />
                    <span class="truncate" :class="{ 'md:sr-only': collapsed }">{{ entry.item.label }}</span>
                </RouterLink>
                <div v-else class="flex flex-col gap-0.5" :data-sidebar-group="entry.group.key">
                    <!-- Opens the group in place, or its flyout while the sidebar shows icons only. -->
                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-2.5 rounded-md px-3 py-2 text-left text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                        :class="{
                            'text-sidebar-strong': entry.active,
                            'md:justify-center': collapsed,
                            'md:bg-sidebar-active md:font-medium': collapsed && entry.active,
                            'md:bg-sidebar-active': collapsed && flyout?.key === entry.group.key,
                        }"
                        :aria-expanded="isIconOnly ? flyout?.key === entry.group.key : isGroupOpen(entry.group)"
                        :aria-controls="isIconOnly ? undefined : groupListId(entry.group)"
                        :aria-haspopup="isIconOnly ? 'true' : undefined"
                        @click="onGroupClick($event, entry.group)"
                        @mouseenter="flyout?.key !== entry.group.key && showTooltip($event, entry.group.label)"
                        @mouseleave="hideTooltip"
                        @focus="flyout?.key !== entry.group.key && showTooltip($event, entry.group.label)"
                        @blur="hideTooltip"
                    >
                        <component :is="icon(entry.group.icon)" class="size-4 flex-none" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate" :class="{ 'md:sr-only': collapsed }">{{ entry.group.label }}</span>
                        <component
                            :is="icon('chevron-down')"
                            class="size-4 flex-none opacity-70 transition-transform duration-150 motion-reduce:transition-none"
                            :class="{ '-rotate-90': !isGroupOpen(entry.group), 'md:hidden': collapsed }"
                            aria-hidden="true"
                        />
                    </button>
                    <div
                        v-show="isGroupOpen(entry.group)"
                        :id="groupListId(entry.group)"
                        class="ml-5 flex flex-col gap-0.5 border-l border-sidebar-active pl-2"
                        :class="{ 'md:hidden': collapsed }"
                    >
                        <RouterLink
                            v-for="item in entry.items"
                            :key="item.key"
                            :to="item.to"
                            class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                            :class="{ 'bg-sidebar-active font-medium text-sidebar-strong': item.active }"
                            :aria-current="item.active ? 'page' : undefined"
                        >
                            <component :is="icon(item.icon)" class="size-4 flex-none" aria-hidden="true" />
                            <span class="truncate">{{ item.label }}</span>
                        </RouterLink>
                    </div>
                </div>
            </template>
        </nav>
        <AppSlot name="sidebar.after-nav" />
        <div class="mt-auto">
            <AppSlot name="sidebar.footer" />
            <div
                v-if="userName || logoutUrl"
                class="flex items-center gap-1 border-t border-sidebar-active px-3 py-3"
                :class="{ 'md:flex-col md:px-2': collapsed }"
                data-sidebar-user
            >
                <RouterLink
                    v-if="userName && accountTo"
                    :to="accountTo"
                    class="flex min-w-0 flex-1 items-center gap-2.5 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                    :class="{ 'md:flex-none md:px-1.5': collapsed }"
                    :aria-label="t('account_open', { name: userName })"
                    :title="collapsed ? undefined : t('account')"
                    data-account-link
                    @mouseenter="showTooltip($event, userName)"
                    @mouseleave="hideTooltip"
                    @focus="showTooltip($event, userName)"
                    @blur="hideTooltip"
                    @click="hideTooltip"
                >
                    <span class="flex size-7 flex-none items-center justify-center rounded-full bg-accent-soft text-xs font-semibold text-accent" aria-hidden="true">{{ userInitial }}</span>
                    <span class="truncate" :class="{ 'md:hidden': collapsed }" aria-hidden="true">{{ userName }}</span>
                </RouterLink>
                <span
                    v-else-if="userName"
                    class="flex min-w-0 flex-1 items-center gap-2.5 px-2 py-1.5 text-sm"
                    :class="{ 'md:flex-none md:px-1.5': collapsed }"
                    @mouseenter="showTooltip($event, userName)"
                    @mouseleave="hideTooltip"
                >
                    <span class="flex size-7 flex-none items-center justify-center rounded-full bg-accent-soft text-xs font-semibold text-accent" aria-hidden="true">{{ userInitial }}</span>
                    <span class="truncate" :class="{ 'md:sr-only': collapsed }">{{ userName }}</span>
                </span>
                <form v-if="logoutUrl" method="POST" :action="logoutUrl" :class="{ 'ml-auto': !userName, 'md:ml-0': collapsed }">
                    <input type="hidden" name="_token" :value="csrfToken ?? ''" />
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer rounded-md p-2 transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                        :aria-label="t('log_out')"
                        :title="collapsed ? undefined : t('log_out')"
                        @mouseenter="showTooltip($event, t('log_out'))"
                        @mouseleave="hideTooltip"
                        @focus="showTooltip($event, t('log_out'))"
                        @blur="hideTooltip"
                    >
                        <component :is="icon('log-out')" class="size-4" aria-hidden="true" />
                    </button>
                </form>
            </div>
        </div>
        <!-- A group's items beside the collapsed sidebar. -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition-[opacity,translate] duration-150 ease-out motion-reduce:transition-none"
                enter-from-class="-translate-x-1 opacity-0"
                leave-active-class="transition-opacity duration-100 ease-in motion-reduce:transition-none"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="flyout && flyoutEntry"
                    ref="flyoutPanel"
                    class="fixed z-50 flex max-h-[calc(100dvh-1rem)] w-56 flex-col gap-0.5 overflow-y-auto rounded-xl bg-sidebar p-1.5 text-sidebar-ink shadow-overlay ring-1 shadow-black/20 ring-sidebar-active"
                    :style="{ top: `${flyout.top}px`, left: `${flyout.left}px` }"
                    role="group"
                    :aria-label="t('navigation_group_items', { group: flyoutEntry.group.label })"
                    data-sidebar-flyout
                    @keydown="moveInFlyout"
                    @focusout="closeFlyoutOnFocusOut"
                >
                    <p class="truncate px-3 pt-1.5 pb-1 text-xs font-semibold tracking-wide text-sidebar-strong uppercase" aria-hidden="true">{{ flyoutEntry.group.label }}</p>
                    <RouterLink
                        v-for="item in flyoutEntry.items"
                        :key="item.key"
                        :to="item.to"
                        class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong focus-visible:bg-sidebar-active"
                        :class="{ 'bg-sidebar-active font-medium text-sidebar-strong': item.active }"
                        :aria-current="item.active ? 'page' : undefined"
                        @click="closeFlyout()"
                    >
                        <component :is="icon(item.icon)" class="size-4 flex-none" aria-hidden="true" />
                        <span class="truncate">{{ item.label }}</span>
                    </RouterLink>
                </div>
            </Transition>
        </Teleport>
        <!-- Hidden from screen readers, because each icon already has its name as its accessible label. -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition-[opacity,translate] duration-150 ease-out motion-reduce:transition-none"
                enter-from-class="-translate-x-1 opacity-0"
                leave-active-class="transition-opacity duration-100 ease-in motion-reduce:transition-none"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="tooltip"
                    class="pointer-events-none fixed z-50 flex -translate-y-1/2 items-center rounded-lg bg-ink px-3 py-1.5 text-xs font-medium whitespace-nowrap text-canvas shadow-overlay shadow-black/20 transition-[top] duration-150 ease-out motion-reduce:transition-none"
                    :style="{ top: `${tooltip.top}px`, left: `${tooltip.left}px` }"
                    aria-hidden="true"
                    data-sidebar-tooltip
                >
                    <!-- The arrow, a rotated square half hidden behind the label, pointing at the icon. -->
                    <span class="absolute top-1/2 -left-1 size-2.5 -translate-y-1/2 rotate-45 rounded-[2px] bg-ink" />
                    <span class="relative">{{ tooltip.label }}</span>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
