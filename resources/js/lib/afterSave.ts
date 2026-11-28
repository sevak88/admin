/** Where the form goes after a save: back to the list, to the record's page, or stays on the form. */
export type AfterSave = 'list' | 'view' | 'stay';

export const AFTER_SAVE_OPTIONS: readonly AfterSave[] = ['list', 'view', 'stay'];

const storageKey = 'admin-after-save';

/**
 * The option last chosen in this browser, for every form, or `list`.
 * Storage can be unavailable, such as in a private window, so failures read as no choice.
 */
export function rememberedAfterSave(): AfterSave {
    try {
        const saved = window.localStorage.getItem(storageKey);

        return AFTER_SAVE_OPTIONS.includes(saved as AfterSave) ? (saved as AfterSave) : 'list';
    } catch {
        return 'list';
    }
}

export function rememberAfterSave(option: AfterSave): void {
    try {
        window.localStorage.setItem(storageKey, option);
    } catch {
        // The choice still applies to this save.
    }
}
