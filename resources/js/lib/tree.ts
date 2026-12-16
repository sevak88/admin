import { nextTick, ref, type Ref } from 'vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import type { ReorderPaging } from '@/lib/reorder';
import { showNotice } from '@/lib/state';
import type { AdminRecord } from '@/types';

type Key = string | number;

/** Where a record goes: under a parent, or the top level for null, after or before one of its new siblings, or last without one. */
export interface TreeMove {
    parent: Key | null;
    after?: Key;
    before?: Key;
}

/** How far one level is indented, in rem. The list's first column and dragging sideways both use it. */
export const TREE_INDENT_REM = 1.5;

export const sameKey = (first: Key | null | undefined, second: Key | null | undefined): boolean =>
    first === null || first === undefined ? second === null || second === undefined : second !== null && second !== undefined && String(first) === String(second);

const depthOf = (record: AdminRecord): number => record.tree?.depth ?? 0;

/** The index after the last row under the row at `index`, in a list in tree order. */
export function subtreeEnd(rows: AdminRecord[], index: number): number {
    const depth = depthOf(rows[index]);
    let end = index + 1;

    while (end < rows.length && depthOf(rows[end]) > depth) {
        end++;
    }

    return end;
}

/** The keys of rows under a collapsed row, which the list leaves out. */
export function hiddenKeys(rows: AdminRecord[], collapsed: Set<string>): Set<string> {
    const hidden = new Set<string>();
    let hidingBelow: number | null = null;

    for (const record of rows) {
        const depth = depthOf(record);

        if (hidingBelow !== null && depth > hidingBelow) {
            hidden.add(String(record.id));

            continue;
        }

        hidingBelow = collapsed.has(String(record.id)) && (record.tree?.children ?? 0) > 0 ? depth : null;
    }

    return hidden;
}

/** How many levels a row and the rows under it span, 1 without children. */
function heightOf(rows: AdminRecord[], index: number): number {
    const depth = depthOf(rows[index]);

    return rows.slice(index, subtreeEnd(rows, index)).reduce((height, record) => Math.max(height, depthOf(record) - depth + 1), 1);
}

/** The rows with the same parent as the record, in order, the record included. */
function siblingsOf(rows: AdminRecord[], record: AdminRecord): AdminRecord[] {
    return rows.filter((candidate) => sameKey(candidate.tree?.parent ?? null, record.tree?.parent ?? null));
}

/**
 * The rows after a move: the record and everything under it in its new place, with new depths, and the parents' child counts updated.
 * Null when a key is not on the page.
 */
export function applyMove(rows: AdminRecord[], id: Key, move: TreeMove): AdminRecord[] | null {
    const index = rows.findIndex((record) => sameKey(record.id, id));

    if (index < 0) {
        return null;
    }

    const end = subtreeEnd(rows, index);
    const block = rows.slice(index, end);
    const rest = [...rows.slice(0, index), ...rows.slice(end)];
    const formerParent = block[0].tree?.parent ?? null;
    const parentIndex = move.parent === null ? -1 : rest.findIndex((record) => sameKey(record.id, move.parent));

    if (move.parent !== null && parentIndex < 0) {
        return null;
    }

    const delta = (parentIndex < 0 ? 0 : depthOf(rest[parentIndex]) + 1) - depthOf(block[0]);
    const moved = block.map((record, position) => ({
        ...record,
        tree: { parent: position === 0 ? move.parent : (record.tree?.parent ?? null), depth: depthOf(record) + delta, children: record.tree?.children ?? 0 },
    }));
    let at: number;

    if (move.after !== undefined) {
        const anchor = rest.findIndex((record) => sameKey(record.id, move.after));

        if (anchor < 0) {
            return null;
        }

        at = subtreeEnd(rest, anchor);
    } else if (move.before !== undefined) {
        at = rest.findIndex((record) => sameKey(record.id, move.before));

        if (at < 0) {
            return null;
        }
    } else {
        at = parentIndex < 0 ? rest.length : subtreeEnd(rest, parentIndex);
    }

    const result = [...rest.slice(0, at), ...moved, ...rest.slice(at)];

    if (sameKey(formerParent, move.parent)) {
        return result;
    }

    return result.map((record) => {
        const change = (sameKey(record.id, move.parent) ? 1 : 0) - (sameKey(record.id, formerParent) ? 1 : 0);

        return change === 0 || !record.tree ? record : { ...record, tree: { ...record.tree, children: record.tree.children + change } };
    });
}

/** Whether two lists show the same rows in the same places. */
function sameTree(first: AdminRecord[], second: AdminRecord[]): boolean {
    return first.length === second.length && first.every((record, index) => sameKey(record.id, second[index].id) && sameKey(record.tree?.parent ?? null, second[index].tree?.parent ?? null));
}

const collapsedStorageKey = (uriKey: string): string => `admin-tree-collapsed:${uriKey}`;

/**
 * The keys of the rows this browser last collapsed in a resource's tree.
 * Storage can be unavailable, such as in a private window, so failures read as all open.
 */
export function rememberedCollapsed(uriKey: string): Set<string> {
    try {
        const saved: unknown = JSON.parse(window.localStorage.getItem(collapsedStorageKey(uriKey)) ?? '[]');

        return new Set(Array.isArray(saved) ? saved.map(String) : []);
    } catch {
        return new Set();
    }
}

export function rememberCollapsed(uriKey: string, collapsed: Set<string>): void {
    try {
        if (collapsed.size > 0) {
            window.localStorage.setItem(collapsedStorageKey(uriKey), JSON.stringify([...collapsed]));
        } else {
            window.localStorage.removeItem(collapsedStorageKey(uriKey));
        }
    } catch {
        // The choice still applies until the page reloads.
    }
}

/**
 * Moves the rows of a nested list by dragging their handle, or with the arrow keys on it, and saves each move.
 *
 * A row carries everything under it. Dragging up and down picks its place, where the row takes the level of the row
 * it lands above, so it moves in among children and out among top level rows, and keeps its own in its own place. Dragging sideways changes that level, one
 * per indent: right puts it under the row above, left moves it out. While dragging, the moving rows' names are drawn
 * at the level a drop would give them. The arrow keys move it among its siblings, right
 * nests it under the sibling above, and left moves it out after its parent. Each move is applied at once and sent
 * as one record, its parent and a sibling to place it by. A failed save puts the rows back.
 *
 * Top level rows also move to the next or previous page, from the row's menu or by dropping them past the table's
 * top or bottom edge, next to that page's nearest top level row.
 */
export function useTreeReorder(
    uriKey: () => string,
    rows: Readonly<Ref<AdminRecord[] | undefined>>,
    visibleRows: () => AdminRecord[],
    canMove: (record: AdminRecord) => boolean,
    maxDepth: () => number | null,
    reveal: (parent: Key) => void,
    paging?: ReorderPaging,
) {
    const draggingId = ref<Key | null>(null);
    const isSaving = ref(false);
    /** The keys of the rows moving with the dragged one, itself included. */
    const draggedKeys = ref<Set<string>>(new Set());
    /** How far the dragged rows are from where they started, in pixels, up and down. */
    const dragOffset = ref(0);
    /** How many levels the dragged rows would move on a drop, so their names show at that level while dragging. */
    const depthShift = ref(0);
    /** How far each passed row slides to make room, in pixels, by key. */
    const shifts = ref<Record<string, number>>({});
    const dropPages = ref<{ previous: number | null; next: number | null } | null>(null);
    const pageTarget = ref<1 | -1 | null>(null);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const all = (): AdminRecord[] => rows.value ?? [];
    const byKey = (key: Key | null | undefined): AdminRecord | undefined => (key === null || key === undefined ? undefined : all().find((record) => sameKey(record.id, key)));

    function focusHandle(record: AdminRecord): void {
        void nextTick(() => document.querySelector<HTMLElement>(`[data-reorder-handle="${CSS.escape(String(record.id))}"]`)?.focus({ preventScroll: true }));
    }

    /** Whether the record, with everything under it, fits at a depth within maxDepth(). */
    function fitsAt(record: AdminRecord, depth: number): boolean {
        const limit = maxDepth();
        const index = all().indexOf(record);

        return limit === null || index < 0 || depth + heightOf(all(), index) <= limit;
    }

    async function commit(record: AdminRecord, move: TreeMove): Promise<void> {
        const before = [...all()];
        const after = applyMove(before, record.id, move);

        if (!after || sameTree(after, before) || isSaving.value) {
            focusHandle(record);

            return;
        }

        rows.value?.splice(0, before.length, ...after);

        if (move.parent !== null) {
            reveal(move.parent);
        }

        focusHandle(record);
        isSaving.value = true;

        try {
            await api.moveRecord(uriKey(), { id: record.id, ...move });
            showNotice(t('reorder_tree_saved', { title: record.title }));
        } catch (error) {
            rows.value?.splice(0, rows.value.length, ...before);
            showNotice((error as ApiError).message, 'error');
        } finally {
            isSaving.value = false;
        }
    }

    /**
     * Where a row dropped among the other visible rows goes: after the `place` first of them, at a depth.
     * The parent is the nearest row above at one level less. Its sibling above is named when there is one, or else its new first sibling.
     */
    function dropMove(others: AdminRecord[], place: number, depth: number): TreeMove {
        const previous: AdminRecord | undefined = others[place - 1];
        let parentRow: AdminRecord | undefined = previous;

        while (parentRow && depthOf(parentRow) > depth - 1) {
            parentRow = byKey(parentRow.tree?.parent);
        }

        const parent = depth === 0 || !parentRow ? null : parentRow.id;

        if (previous && depthOf(previous) >= depth) {
            let sibling: AdminRecord | undefined = previous;

            while (sibling && depthOf(sibling) > depth) {
                sibling = byKey(sibling.tree?.parent);
            }

            if (sibling) {
                return { parent, after: sibling.id };
            }
        }

        const first = all().find((record) => !draggedKeys.value.has(String(record.id)) && sameKey(record.tree?.parent ?? null, parent));

        return first ? { parent, before: first.id } : { parent };
    }

    /**
     * Follow the pointer from the handle, as the flat list does, and also sideways for the depth.
     * The rows are measured once, when the drag starts.
     */
    function startDrag(record: AdminRecord, event: PointerEvent): void {
        if (event.button !== 0) {
            return;
        }

        (event.currentTarget as HTMLElement).focus({ preventScroll: true });

        if (isSaving.value || !canMove(record)) {
            return;
        }

        const body = (event.currentTarget as HTMLElement).closest('tbody');
        const visible = visibleRows();
        const start = visible.indexOf(record);

        if (start < 0 || !body) {
            return;
        }

        const end = subtreeEnd(visible, start);
        const boxes = visible.map((_, index) => body.rows[index]?.getBoundingClientRect());
        const firstBox = boxes[start];
        const lastBox = boxes[end - 1];

        if (!firstBox || !lastBox) {
            return;
        }

        const blockHeight = lastBox.bottom - firstBox.top;
        const blockTop = firstBox.top + window.scrollY;
        const blockMiddle = blockTop + blockHeight / 2;
        const others = [...visible.slice(0, start), ...visible.slice(end)];
        const middles = [...boxes.slice(0, start), ...boxes.slice(end)].map((box) => (box ? box.top + box.height / 2 + window.scrollY : 0));
        const tableTop = (boxes[0]?.top ?? firstBox.top) + window.scrollY;
        const tableBottom = (boxes[boxes.length - 1]?.bottom ?? lastBox.bottom) + window.scrollY;
        const indent = TREE_INDENT_REM * parseFloat(getComputedStyle(document.documentElement).fontSize);
        const startX = event.clientX;
        const startY = event.clientY + window.scrollY;
        const startDepth = depthOf(record);
        const current = paging?.current() ?? 1;
        let drop: { place: number; depth: number } | null = { place: start, depth: startDepth };

        event.preventDefault();
        draggingId.value = record.id;
        draggedKeys.value = new Set(all().slice(all().indexOf(record), subtreeEnd(all(), all().indexOf(record))).map((row) => String(row.id)));
        dragOffset.value = 0;
        depthShift.value = 0;
        shifts.value = {};
        pageTarget.value = null;
        dropPages.value = { previous: canMoveToPage(record, -1) ? current - 1 : null, next: canMoveToPage(record, 1) ? current + 1 : null };
        document.documentElement.classList.add('admin-reordering');

        const onMove = (moveEvent: PointerEvent): void => {
            const pointer = moveEvent.clientY + window.scrollY;
            const y = Math.min(Math.max(pointer - startY, tableTop - blockTop), tableBottom - blockTop - blockHeight);

            pageTarget.value = pointer > tableBottom && dropPages.value?.next ? 1 : pointer < tableTop && dropPages.value?.previous ? -1 : null;

            const place = middles.filter((middle) => middle < blockMiddle + y).length;
            const previous = others[place - 1];
            const next = others[place];
            const deepest = previous ? depthOf(previous) + 1 : 0;
            const shallowest = next ? depthOf(next) : 0;
            // In its own place the row keeps its level. Elsewhere it takes the level of the row it lands above, so it moves in
            // among children and out among top level rows. Dragging sideways moves it in or out from there.
            const base = place === start ? startDepth : next ? depthOf(next) : 0;
            const wanted = base + Math.round((moveEvent.clientX - startX) / indent);
            const limit = maxDepth();
            const ceiling = limit === null ? deepest : Math.min(deepest, limit - heightOf(all(), all().indexOf(record)));
            const depth = Math.min(Math.max(wanted, shallowest), ceiling);

            drop = ceiling < shallowest ? null : { place, depth };
            dragOffset.value = y;
            depthShift.value = (drop?.depth ?? startDepth) - startDepth;
            shifts.value = Object.fromEntries(
                others.map((other, index) => {
                    const wasBefore = index < start;
                    const isBefore = index < place;

                    return [String(other.id), wasBefore === isBefore ? 0 : isBefore ? -blockHeight : blockHeight];
                }),
            );
        };

        const onEnd = (): void => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onEnd);
            window.removeEventListener('pointercancel', onEnd);
            document.documentElement.classList.remove('admin-reordering');

            const target = pageTarget.value;
            const move = drop === null ? null : dropMove(others, drop.place, drop.depth);

            pageTarget.value = null;
            dropPages.value = null;
            draggingId.value = null;
            dragOffset.value = 0;
            depthShift.value = 0;
            shifts.value = {};
            draggedKeys.value = new Set();

            if (target !== null) {
                void moveToPage(record, target);
            } else if (move) {
                void commit(record, move);
            } else {
                focusHandle(record);
            }
        };

        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onEnd);
        window.addEventListener('pointercancel', onEnd);
    }

    /** The transform of a row while one is dragged: the dragged rows follow the pointer, and the others slide. */
    function rowStyle(record: AdminRecord): Record<string, string> | undefined {
        if (draggingId.value === null) {
            return undefined;
        }

        if (draggedKeys.value.has(String(record.id))) {
            return { transform: `translateY(${dragOffset.value}px)`, position: 'relative', zIndex: '10' };
        }

        return { transform: `translateY(${shifts.value[String(record.id)] ?? 0}px)`, transition: reducedMotion.matches ? 'none' : 'transform 150ms ease' };
    }

    /** The level a row's name is drawn at: where a drop would put it while it is dragged, or its own. */
    function displayDepth(record: AdminRecord): number {
        return depthOf(record) + (draggedKeys.value.has(String(record.id)) ? depthShift.value : 0);
    }

    /** Up and down move among siblings, right nests under the sibling above, and left moves out after the parent. */
    async function onHandleKey(record: AdminRecord, event: KeyboardEvent): Promise<void> {
        if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)) {
            return;
        }

        event.preventDefault();

        if (isSaving.value || !canMove(record)) {
            return;
        }

        const parent = record.tree?.parent ?? null;
        const siblings = siblingsOf(all(), record);
        const place = siblings.indexOf(record);
        const above = siblings[place - 1];
        const below = siblings[place + 1];

        if (event.key === 'ArrowUp' && above) {
            await commit(record, { parent, before: above.id });
        } else if (event.key === 'ArrowDown' && below) {
            await commit(record, { parent, after: below.id });
        } else if (event.key === 'ArrowRight' && above && fitsAt(record, depthOf(above) + 1)) {
            const lastChild = all().filter((candidate) => sameKey(candidate.tree?.parent ?? null, above.id)).pop();

            await commit(record, lastChild ? { parent: above.id, after: lastChild.id } : { parent: above.id });
        } else if (event.key === 'ArrowLeft' && parent !== null) {
            const parentRow = byKey(parent);

            if (parentRow) {
                await commit(record, { parent: parentRow.tree?.parent ?? null, after: parentRow.id });
            }
        }
    }

    /** Whether a top level row may move to a page in that direction. */
    function canMoveToPage(record: AdminRecord, by: 1 | -1): boolean {
        if (!paging || depthOf(record) !== 0 || !paging.canMove(record)) {
            return false;
        }

        const target = paging.current() + by;

        return target >= 1 && target <= paging.last();
    }

    /**
     * Move a top level row to the start of the next page, after that page's first top level row once this one has left,
     * or to the end of the previous page, before its last. Then open that page with the focus on the row's handle.
     */
    async function moveToPage(record: AdminRecord, by: 1 | -1): Promise<void> {
        if (!paging || isSaving.value || !canMoveToPage(record, by)) {
            return;
        }

        const target = paging.current() + by;
        const query = new URLSearchParams(paging.query());

        query.set('page', String(target));
        isSaving.value = true;

        try {
            const topLevel = (await api.records(uriKey(), query)).data.filter((row) => depthOf(row) === 0);
            const neighbour = by === 1 ? topLevel[0] : topLevel[topLevel.length - 1];

            if (!neighbour) {
                return;
            }

            await api.moveRecord(uriKey(), by === 1 ? { id: record.id, parent: null, after: neighbour.id } : { id: record.id, parent: null, before: neighbour.id });
            showNotice(t('reorder_moved_page', { title: record.title, page: String(target) }));
            await paging.show(target);
            await nextTick();
            document.querySelector<HTMLElement>(`[data-reorder-handle="${CSS.escape(String(record.id))}"]`)?.focus();
        } catch (error) {
            showNotice((error as ApiError).message, 'error');
        } finally {
            isSaving.value = false;
        }
    }

    function canMoveToTop(record: AdminRecord): boolean {
        return depthOf(record) > 0 && canMove(record);
    }

    /** Move a nested row to the top level, right after the top level row it was under. */
    async function moveToTop(record: AdminRecord): Promise<void> {
        let topRow: AdminRecord | undefined = record;

        while (topRow && depthOf(topRow) > 0) {
            topRow = byKey(topRow.tree?.parent);
        }

        await commit(record, topRow ? { parent: null, after: topRow.id } : { parent: null });
    }

    return { draggingId, isSaving, dropPages, pageTarget, startDrag, onHandleKey, rowStyle, displayDepth, canMoveToPage, moveToPage, canMoveToTop, moveToTop };
}
