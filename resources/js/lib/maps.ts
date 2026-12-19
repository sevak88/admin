import type { Component } from 'vue';

/**
 * Map drivers by name. Leaflet and Google are in dist/admin-maps.js, which registers both when it loads.
 * Plugins register theirs with window.Admin.map(), and a provider names one in its `map` option.
 */
const drivers = new Map<string, Component>();

let pendingLoad: Promise<void> | null = null;

/**
 * Register a map driver: a Vue component taking MapProps that emits `update:marker`. Registering a core name replaces it.
 */
export function registerMapDriver(name: string, component: Component): void {
    drivers.set(name, component);
}

/**
 * Resolve the map driver for a name, loading dist/admin-maps.js the first time.
 *
 * A failed load is forgotten, so the next map tries again.
 */
export async function loadMapDriver(name: string): Promise<Component> {
    const registered = drivers.get(name);

    if (registered) {
        return registered;
    }

    pendingLoad ??= new Promise<void>((resolve, reject) => {
        const mapsUrl = window.AdminConfig.mapsUrl;

        if (!mapsUrl) {
            reject(new Error('The maps asset is missing.'));

            return;
        }

        const script = document.createElement('script');

        script.src = mapsUrl;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('The maps did not load.'));
        document.head.append(script);
    }).catch((error: unknown) => {
        pendingLoad = null;

        throw error;
    });

    await pendingLoad;

    const loaded = drivers.get(name);

    if (!loaded) {
        throw new Error(`No map driver is registered as "${name}".`);
    }

    return loaded;
}
