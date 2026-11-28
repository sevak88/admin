import { type Component, markRaw, shallowReactive } from 'vue';

/**
 * Screen parts a host has replaced, keyed by part name, such as sidebar.
 *
 * Screens ask for a part by name with their own component as the fallback, so an
 * unregistered part always renders the package's version.
 */
const replacedParts = shallowReactive<Record<string, Component>>({});

/**
 * Components hosts add to a named slot point, such as sidebar.after-nav, in registration order.
 */
const slotComponents = shallowReactive<Record<string, Component[]>>({});

export function registerPart(name: string, component: Component): void {
    replacedParts[name] = markRaw(component);
}

export function resolvePart(name: string, fallback: Component): Component {
    return replacedParts[name] ?? fallback;
}

export function registerSlot(name: string, component: Component): void {
    slotComponents[name] = [...(slotComponents[name] ?? []), markRaw(component)];
}

export function componentsInSlot(name: string): Component[] {
    return slotComponents[name] ?? [];
}
