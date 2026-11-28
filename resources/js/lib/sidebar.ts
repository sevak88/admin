const storageKey = 'admin-sidebar-collapsed';

/**
 * Whether this browser last collapsed the desktop sidebar to icons.
 * Storage can be unavailable, such as in a private window, so failures read as expanded.
 */
export function rememberedSidebarCollapsed(): boolean {
    try {
        return window.localStorage.getItem(storageKey) === '1';
    } catch {
        return false;
    }
}

export function rememberSidebarCollapsed(isCollapsed: boolean): void {
    try {
        if (isCollapsed) {
            window.localStorage.setItem(storageKey, '1');
        } else {
            window.localStorage.removeItem(storageKey);
        }
    } catch {
        // The choice still applies until the page reloads.
    }
}
