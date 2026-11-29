<!-- The sidebar, with the app name, the resource menu, and the user and Log out at the bottom. From the md breakpoint, collapsed shows icons only, with a tooltip naming each one. -->
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import AppSlot from '@/components/AppSlot.vue';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';

interface SidebarItem {
    key: string;
    label: string;
    icon: string;
    to: string | Record<string, unknown>;
    active: boolean;
}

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
const root = ref<HTMLElement>();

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
    }
}

watch(() => props.collapsed, hideTooltip);

onMounted(() => {
    document.addEventListener('keydown', hideTooltipOnEscape);
    document.addEventListener('scroll', hideTooltip, true);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', hideTooltipOnEscape);
    document.removeEventListener('scroll', hideTooltip, true);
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
            <RouterLink
                v-for="item in items"
                :key="item.key"
                :to="item.to"
                class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm transition-colors hover:bg-sidebar-active hover:text-sidebar-strong"
                :class="{ 'bg-sidebar-active font-medium text-sidebar-strong': item.active, 'md:justify-center': collapsed }"
                :aria-current="item.active ? 'page' : undefined"
                @mouseenter="showTooltip($event, item.label)"
                @mouseleave="hideTooltip"
                @focus="showTooltip($event, item.label)"
                @blur="hideTooltip"
                @click="hideTooltip"
            >
                <component :is="icon(item.icon)" class="size-4 flex-none" aria-hidden="true" />
                <span class="truncate" :class="{ 'md:sr-only': collapsed }">{{ item.label }}</span>
            </RouterLink>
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
