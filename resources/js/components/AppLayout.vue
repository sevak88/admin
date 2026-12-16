<script setup lang="ts">
import { CircleAlert, CircleCheck, LogOut, Menu, PanelLeftClose, PanelLeftOpen, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, type ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { resolvePart } from '@/lib/parts';
import { rememberedSidebarCollapsed, rememberSidebarCollapsed } from '@/lib/sidebar';
import { currentRecordTitle, notice, noticeTone, resources, resourcesError, showNotice, useResource, userName } from '@/lib/state';
import SidebarPart from '@/parts/SidebarPart.vue';
import TopbarPart from '@/parts/TopbarPart.vue';

const config = window.AdminConfig;
const route = useRoute();
const isMenuOpen = ref(false);
const menuButton = ref<HTMLButtonElement>();
const closeButton = ref<HTMLButtonElement>();
const hasLocaleChoice = Object.keys(config.locales).length > 1;
const theme = ref(window.AdminTheme.current());

const sidebar = resolvePart('sidebar', SidebarPart);
const topbar = resolvePart('topbar', TopbarPart);

/**
 * A sidebar published before the collapsed prop existed cannot draw icons only, so it keeps its full width and gets no toggle.
 */
const canCollapseSidebar = (() => {
    const props = (sidebar as { props?: unknown }).props;

    return Array.isArray(props) ? props.includes('collapsed') : typeof props === 'object' && props !== null && 'collapsed' in props;
})();
const isSidebarCollapsed = ref(canCollapseSidebar && rememberedSidebarCollapsed());

const isLeavingImpersonation = ref(false);

/**
 * Return to the super admin's own account. The page reloads, because the user, the sidebar and every permission change.
 */
async function leaveImpersonation(): Promise<void> {
    isLeavingImpersonation.value = true;

    try {
        window.location.assign(await api.leaveImpersonation());
    } catch (error) {
        showNotice((error as ApiError).message, 'error');
        isLeavingImpersonation.value = false;
    }
}

function toggleSidebar(): void {
    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    rememberSidebarCollapsed(isSidebarCollapsed.value);
}
const resource = useResource(() => String(route.params.resource ?? ''));

const currentPageLabel = computed(() => {
    if (route.name === 'records.create') {
        return t('create_named', { name: resource.value?.singular_label.toLowerCase() ?? '' });
    }

    if (route.name === 'records.edit') {
        return t('edit');
    }

    return route.name === 'records.show' ? currentRecordTitle.value : null;
});

const navigationGroups = window.AdminConfig.navigationGroups ?? [];
const groupPositions = new Map(navigationGroups.map((group, position) => [group.key, position]));

/**
 * The sidebar's links, with each one's group. The dashboard and items outside every group come first, then each group
 * in its declared order, then Backups and Logs, so a sidebar published before groups existed still lists every link, grouped together.
 */
const sidebarItems = computed(() => {
    const groupOf = (key: string | null | undefined) => navigationGroups.find((group) => group.key === key) ?? null;
    const items = [
        // The double underscore keeps the key apart from resource URI keys, such as a resource named dashboard.
        ...(window.AdminConfig.dashboard
            ? [{ key: '__dashboard', label: t('dashboard'), icon: 'layout-dashboard', to: { name: 'home' }, active: route.name === 'home', group: null }]
            : []),
        ...resources.value.map((item) => ({
            key: item.uri_key,
            label: item.label,
            icon: item.icon,
            to: { name: 'records.index', params: { resource: item.uri_key } },
            active: route.params.resource === item.uri_key,
            group: groupOf(item.group),
        })),
        ...(window.AdminConfig.backups
            ? [{ key: '__backups', label: t('backups'), icon: 'archive', to: { name: 'backups' }, active: route.name === 'backups', group: null }]
            : []),
        ...(window.AdminConfig.logs
            ? [{ key: '__logs', label: t('logs'), icon: 'scroll-text', to: { name: 'logs' }, active: route.name === 'logs', group: null }]
            : []),
    ];
    // Backups and Logs stay last, below every group.
    const rank = (item: (typeof items)[number]) =>
        item.key === '__logs' || item.key === '__backups' ? Number.POSITIVE_INFINITY : item.group === null ? -1 : (groupPositions.get(item.group.key) ?? -1);

    // Array.prototype.sort is stable, so items keep their order within a group.
    return items.sort((first, second) => rank(first) - rank(second));
});

const breadcrumbs = computed(() => {
    if (route.name === 'home') {
        return [{ label: t('dashboard') }];
    }

    if (route.name === 'account') {
        return [{ label: t('account') }];
    }

    if (route.name === 'backups') {
        return [{ label: t('backups') }];
    }

    if (route.name === 'logs') {
        return route.params.file ? [{ label: t('logs'), to: { name: 'logs' } }, { label: String(route.params.file) }] : [{ label: t('logs') }];
    }

    if (!resource.value) {
        return [];
    }

    const crumbs: { label: string; to?: { name: string; params: Record<string, string> } }[] = [
        { label: resource.value.label, to: { name: 'records.index', params: { resource: resource.value.uri_key } } },
    ];

    if (route.name === 'records.history') {
        crumbs.push({ label: currentRecordTitle.value ?? '', to: { name: 'records.show', params: { resource: resource.value.uri_key, id: String(route.params.id) } } });
        crumbs.push({ label: t('audit_heading') });
    } else if (currentPageLabel.value) {
        crumbs.push({ label: currentPageLabel.value });
    }

    return crumbs;
});

function closeOnEscape(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isMenuOpen.value) {
        isMenuOpen.value = false;
    }
}

function toggleTheme(): void {
    theme.value = window.AdminTheme.toggle();
}

watch(
    () => route.fullPath,
    () => {
        isMenuOpen.value = false;
    },
);

/**
 * Keep the page still behind the drawer, and move focus so keyboard users stay in step with it.
 */
watch(isMenuOpen, async (isOpen) => {
    document.body.style.overflow = isOpen ? 'hidden' : '';

    await nextTick();

    if (isOpen) {
        closeButton.value?.focus();
    } else if (!desktopLayout.matches) {
        menuButton.value?.focus();
    }
});

const desktopLayout = window.matchMedia('(min-width: 48rem)');

function closeOnDesktop(): void {
    if (desktopLayout.matches) {
        isMenuOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    desktopLayout.addEventListener('change', closeOnDesktop);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', closeOnEscape);
    desktopLayout.removeEventListener('change', closeOnDesktop);
    document.body.style.overflow = '';
});
</script>

<template>
    <div
        class="min-h-dvh md:grid md:gap-x-2 md:transition-[grid-template-columns] md:duration-200 motion-reduce:transition-none"
        :class="isSidebarCollapsed ? 'md:grid-cols-[4.5rem_1fr]' : 'md:grid-cols-[15.5rem_1fr]'"
    >
        <div
            v-if="isMenuOpen"
            data-drawer-backdrop
            class="fixed inset-0 z-30 bg-black/50 md:hidden"
            aria-hidden="true"
            @click="isMenuOpen = false"
        />

        <aside
            id="admin-navigation"
            class="fixed inset-y-2 left-2 z-40 w-64 max-w-[85vw] overflow-x-hidden overflow-y-auto rounded-2xl bg-sidebar text-sidebar-ink shadow-panel motion-reduce:[transition:none] md:visible md:sticky md:top-2 md:z-auto md:my-2 md:ml-2 md:h-[calc(100dvh-1rem)] md:w-auto md:max-w-none md:translate-x-0"
            :class="isMenuOpen ? 'visible translate-x-0 [transition:translate_200ms]' : 'invisible -translate-x-[calc(100%+0.5rem)] [transition:translate_200ms,visibility_0s_200ms]'"
        >
            <component
                :is="sidebar"
                :app-name="config.appName"
                :logo-url="config.logoUrl"
                :dark-logo-url="config.darkLogoUrl"
                :items="sidebarItems"
                :collapsed="canCollapseSidebar ? isSidebarCollapsed : undefined"
                :user-name="userName"
                :account-to="config.accountEnabled ? { name: 'account' } : null"
                :logout-url="config.logoutUrl"
                :csrf-token="config.csrfToken"
            >
                <template #close>
                    <button
                        ref="closeButton"
                        type="button"
                        class="rounded-md p-1.5 text-sidebar-strong hover:bg-sidebar-active md:hidden"
                        :aria-label="t('close_menu')"
                        @click="isMenuOpen = false"
                    >
                        <X class="size-5" aria-hidden="true" />
                    </button>
                </template>
            </component>
        </aside>

        <div class="flex min-w-0 flex-col" :inert="isMenuOpen">
            <!-- Sticky in the page colour, so content scrolling under the floating topbar never shows around it, while the bar's own shadow still draws on top. -->
            <div class="sticky top-0 z-10 bg-canvas px-2 pt-2" data-topbar-frame>
                <!-- Outside the topbar part, so a published topbar still shows the way back. -->
                <div
                    v-if="config.impersonation"
                    role="status"
                    class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-2xl bg-warning-soft px-4 py-2 text-sm text-ink shadow-panel"
                    data-impersonation-banner
                >
                    <p class="min-w-0 flex-1">
                        {{
                            config.impersonation.userEmail
                                ? t('impersonating_with_email', { name: userName ?? '', email: config.impersonation.userEmail })
                                : t('impersonating', { name: userName ?? '' })
                        }}
                    </p>
                    <button
                        type="button"
                        class="inline-flex flex-none cursor-pointer items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 font-medium text-ink shadow-control transition-colors hover:bg-raised disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLeavingImpersonation"
                        @click="leaveImpersonation"
                    >
                        <LogOut class="size-4" aria-hidden="true" />
                        {{ t('impersonation_leave') }}
                    </button>
                </div>
                <component
                    :is="topbar"
                    :breadcrumbs="breadcrumbs"
                    :user-name="userName"
                    :account-to="config.accountEnabled ? { name: 'account' } : null"
                    :logout-url="config.logoutUrl"
                    :csrf-token="config.csrfToken"
                    :theme="theme"
                    :has-locale-choice="hasLocaleChoice"
                    @toggle-theme="toggleTheme"
                >
                    <template #menu-button>
                        <button
                            ref="menuButton"
                            type="button"
                            class="-ml-1.5 flex-none rounded-md p-1.5 text-ink hover:bg-raised md:hidden"
                            :aria-expanded="isMenuOpen"
                            aria-controls="admin-navigation"
                            :aria-label="t('menu')"
                            @click="isMenuOpen = true"
                        >
                            <Menu class="size-5" aria-hidden="true" />
                        </button>
                        <!-- Desktop only: the drawer below md always shows the full sidebar. -->
                        <button
                            v-if="canCollapseSidebar"
                            type="button"
                            class="-ml-1.5 hidden flex-none cursor-pointer rounded-md p-1.5 text-ink hover:bg-raised md:inline-flex"
                            :aria-expanded="!isSidebarCollapsed"
                            aria-controls="admin-navigation"
                            :aria-label="isSidebarCollapsed ? t('expand_sidebar') : t('collapse_sidebar')"
                            :title="isSidebarCollapsed ? t('expand_sidebar') : t('collapse_sidebar')"
                            data-sidebar-toggle
                            @click="toggleSidebar"
                        >
                            <PanelLeftOpen v-if="isSidebarCollapsed" class="size-5" aria-hidden="true" />
                            <PanelLeftClose v-else class="size-5" aria-hidden="true" />
                        </button>
                    </template>
                </component>
            </div>

            <main class="min-w-0 px-2 py-6">
                <p v-if="resourcesError" role="alert" class="rounded-md bg-danger-soft px-4 py-3 text-sm text-danger">{{ resourcesError }}</p>
                <slot v-else />
            </main>
        </div>

        <p
            v-if="notice"
            role="status"
            class="fixed right-4 bottom-4 z-50 flex max-w-sm items-center gap-2 rounded-lg border border-line bg-surface px-4 py-3 text-sm text-ink shadow-overlay"
        >
            <CircleAlert v-if="noticeTone === 'error'" class="size-4 flex-none text-danger" aria-hidden="true" />
            <CircleCheck v-else class="size-4 flex-none text-success" aria-hidden="true" />
            {{ notice }}
        </p>
    </div>
</template>
