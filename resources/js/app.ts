import '../css/admin.css';
import * as Vue from 'vue';
import { createApp } from 'vue';
import { createRouter, createWebHistory, RouterLink, useRoute, useRouter } from 'vue-router';
import App from '@/App.vue';
import AppActions from '@/components/AppActions.vue';
import AppButton from '@/components/AppButton.vue';
import AppChart from '@/components/AppChart.vue';
import AppCheckbox from '@/components/AppCheckbox.vue';
import AppDatePicker from '@/components/AppDatePicker.vue';
import AppExport from '@/components/AppExport.vue';
import AppGlobalSearch from '@/components/AppGlobalSearch.vue';
import AppFieldValue from '@/components/AppFieldValue.vue';
import AppFileManager from '@/components/AppFileManager.vue';
import AppPasswordInput from '@/components/AppPasswordInput.vue';
import AppPopoverLayer from '@/components/AppPopoverLayer.vue';
import AppSelect from '@/components/AppSelect.vue';
import AppSlot from '@/components/AppSlot.vue';
import AppSystemInfo from '@/components/AppSystemInfo.vue';
import AppWidgetGrid from '@/components/AppWidgetGrid.vue';
import AuthInput from '@/components/AuthInput.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { registerField } from '@/fields/registry';
import { inputClasses } from '@/fields/styles';
import { registerFilter } from '@/filters/registry';
import { api, request } from '@/lib/api';
import { registerRichTextEditor } from '@/lib/editor';
import { registerMapDriver } from '@/lib/maps';
import { t } from '@/lib/i18n';
import { icon } from '@/lib/icons';
import { formatNumber } from '@/lib/numbers';
import { registerPart, registerSlot } from '@/lib/parts';
import { loadResources, showNotice } from '@/lib/state';
import { registerView } from '@/lib/views';
import AccountPage from '@/pages/AccountPage.vue';
import DashboardPage from '@/pages/DashboardPage.vue';
import BackupsPage from '@/pages/BackupsPage.vue';
import LogsPage from '@/pages/LogsPage.vue';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import ResourceScreen from '@/pages/ResourceScreen.vue';
import { registerWidget } from '@/widgets/registry';

window.Admin = {
    AppActions,
    AppButton,
    AppChart,
    AppCheckbox,
    AppDatePicker,
    AppExport,
    AppGlobalSearch,
    AppFieldValue,
    AppFileManager,
    AppPasswordInput,
    AppPopoverLayer,
    AppSelect,
    AppSlot,
    AppSystemInfo,
    AppWidgetGrid,
    editor: registerRichTextEditor,
    field: registerField,
    fieldOptionPage: api.fieldOptionPage,
    fieldOptions: api.fieldOptions,
    filter: registerFilter,
    filterOptionPage: api.filterOptionPage,
    formatNumber,
    generateSlug: api.generateSlug,
    icon,
    inputClasses,
    LocaleSwitcher,
    map: registerMapDriver,
    notify: showNotice,
    part: registerPart,
    relationOptionPage: api.relationOptionPage,
    request,
    RouterLink,
    slot: registerSlot,
    t,
    uploadFile: api.uploadFile,
    useRoute,
    useRouter,
    view: registerView,
    Vue,
    widget: registerWidget,
};

/**
 * Build the router on the admin application only, because auth pages load this script too.
 */
const createAdminRouter = () =>
    createRouter({
        history: createWebHistory(window.AdminConfig.basePath),
        routes: [
            { path: '/', name: 'home', component: DashboardPage },
            { path: '/resources/:resource', name: 'records.index', component: ResourceScreen, props: { screen: 'index' } },
            { path: '/resources/:resource/create', name: 'records.create', component: ResourceScreen, props: { screen: 'create' } },
            { path: '/resources/:resource/records/:id', name: 'records.show', component: ResourceScreen, props: { screen: 'show' } },
            { path: '/resources/:resource/records/:id/edit', name: 'records.edit', component: ResourceScreen, props: { screen: 'edit' } },
            { path: '/resources/:resource/records/:id/history', name: 'records.history', component: ResourceScreen, props: { screen: 'history' } },
            { path: '/account', name: 'account', component: AccountPage },
            { path: '/logs/:file?', name: 'logs', component: LogsPage },
            { path: '/backups', name: 'backups', component: BackupsPage },
            { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundPage },
        ],
    });

// Module scripts run before DOMContentLoaded, so plugins loaded after this one register in time.
document.addEventListener('DOMContentLoaded', async () => {
    const root = document.getElementById('admin');

    if (!root) {
        return;
    }

    await loadResources();

    createApp(App).use(createAdminRouter()).mount(root);
});

// Auth pages are Blade, with a native language select as the fallback without JavaScript.
document.querySelectorAll<HTMLElement>('[data-admin-locale-switcher]').forEach((element) => {
    createApp(LocaleSwitcher).mount(element);
});

/**
 * Replace each native input on the auth pages with AuthInput.
 *
 * It keeps the input's name, id and autocomplete for the form and password
 * managers, and any value the server or the browser filled in before this script ran.
 */
document.querySelectorAll<HTMLElement>('[data-admin-input]').forEach((element) => {
    const input = element.querySelector('input');

    if (!input) {
        return;
    }

    createApp(AuthInput, {
        type: input.type,
        name: input.name,
        initialValue: input.value,
        inputId: input.id || undefined,
        autocomplete: input.getAttribute('autocomplete') ?? undefined,
        required: input.required,
        autofocus: input.autofocus || document.activeElement === input,
        invalid: input.getAttribute('aria-invalid') === 'true',
        describedBy: input.getAttribute('aria-describedby') ?? undefined,
    }).mount(element);
});
