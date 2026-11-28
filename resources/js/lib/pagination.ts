/**
 * Build the page numbers to show, with null marking a gap.
 *
 * Short lists show every page. Long lists show the first, last and current
 * pages, and the pages next to the current one.
 */
export function pageNumbers(currentPage: number, lastPage: number): (number | null)[] {
    if (lastPage <= 7) {
        return Array.from({ length: lastPage }, (_, index) => index + 1);
    }

    const pages = [...new Set([1, currentPage - 1, currentPage, currentPage + 1, lastPage])]
        .filter((page) => page >= 1 && page <= lastPage)
        .sort((first, second) => first - second);

    return pages.flatMap((page, index) => {
        const gap = page - (pages[index - 1] ?? page);

        if (gap === 2) {
            return [page - 1, page];
        }

        return gap > 2 ? [null, page] : [page];
    });
}

const perPageStorageKey = (uriKey: string): string => `admin-per-page:${uriKey}`;

/**
 * Get the page size last chosen for a resource in this browser, or null.
 * Storage can be unavailable, such as in a private window, so failures read as no choice.
 */
export function rememberedPerPage(uriKey: string): number | null {
    try {
        const size = Number(window.localStorage.getItem(perPageStorageKey(uriKey)));

        return Number.isInteger(size) && size > 0 ? size : null;
    } catch {
        return null;
    }
}

export function rememberPerPage(uriKey: string, size: number): void {
    try {
        window.localStorage.setItem(perPageStorageKey(uriKey), String(size));
    } catch {
        // The choice still applies through the URL.
    }
}
