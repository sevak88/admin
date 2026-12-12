import { type Component, markRaw, shallowReactive } from 'vue';

/**
 * Components hosts draw in place of a resource's screens, keyed by the path Resource::views() names, such as orders/Show.vue.
 */
const views = shallowReactive<Record<string, Component>>({});

export function registerView(path: string, component: Component): void {
    views[path] = markRaw(component);
}

export function resolveView(path: string): Component | null {
    return views[path] ?? null;
}

/**
 * Keep the props the view declares, because Vue writes undeclared ones onto its root element as attributes.
 */
export function declaredProps(component: Component, values: Record<string, unknown>): Record<string, unknown> {
    const declared = (component as { props?: string[] | Record<string, unknown> }).props;
    const names = Array.isArray(declared) ? declared : Object.keys(declared ?? {});

    return Object.fromEntries(Object.entries(values).filter(([name]) => names.includes(name)));
}
