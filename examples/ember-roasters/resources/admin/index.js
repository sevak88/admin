// Every published field, screen part and widget registers itself from its file name, such as
// fields/TextField.vue as the text field, parts/SidebarPart.vue as the sidebar part and
// widgets/MetricWidget.vue as the metric widget.
// Delete a file and build again to go back to the package's version.
const fields = import.meta.glob('./fields/*Field.vue', { eager: true, import: 'default' });
const parts = import.meta.glob('./parts/*Part.vue', { eager: true, import: 'default' });
const widgets = import.meta.glob('./widgets/*Widget.vue', { eager: true, import: 'default' });

const kebab = (name) => name.replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();

function registerAll(files, suffix, register) {
    for (const [path, component] of Object.entries(files)) {
        register(kebab(path.split('/').pop().slice(0, -`${suffix}.vue`.length)), component);
    }
}

registerAll(fields, 'Field', window.Admin.field);
registerAll(parts, 'Part', window.Admin.part);
registerAll(widgets, 'Widget', window.Admin.widget);

// Add your own components below, for example:
// import ExtraLinks from './ExtraLinks.vue';
// window.Admin.slot('sidebar.after-nav', ExtraLinks);

import ShopLink from './ShopLink.vue';

window.Admin.slot('dashboard.actions', ShopLink);

// Every views/**/*.vue file can be named in a resource's views(), such as orders/Show.vue.
for (const [path, component] of Object.entries(import.meta.glob('./views/**/*.vue', { eager: true, import: 'default' }))) {
    window.Admin.view(path.slice('./views/'.length), component);
}
