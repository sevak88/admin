import { nextTick, ref, type Ref } from 'vue';
import { api, ApiError } from '@/lib/api';
import { t } from '@/lib/i18n';
import { showNotice } from '@/lib/state';
import type { AdminRecord } from '@/types';

/** What a move to another page needs from the list: its page numbers, its request, and a way to open another page. */
export interface ReorderPaging {
    /** Whether the row may move to another page. A page with one row can still send it away. */
    canMove: (record: AdminRecord) => boolean;
    current: () => number;
    last: () => number;
    query: () => URLSearchParams;
    /** Open a page of the list, resolving once its rows have loaded. */
    show: (page: number) => Promise<void>;
}

/**
 * Moves the rows of a list page by dragging their handle, or with the arrow keys on it, and saves the new order.
 *
 * While dragging, the row follows the pointer and the rows it passes slide out of its way, all with transforms, so
 * the table never re-renders mid-drag. The order is applied when the row is dropped. The page's keys are sent in
 * their new order, and the server hands the rows their own positions back, so other pages keep theirs.
 * A failed save puts the rows back.
 *
 * A row also moves to the start of the next page, or the end of the previous one. The page's keys are sent with the
 * nearest record of that page, placed on the far side of it, so the records swap positions just as for a drag. That
 * happens from the row's menu, or by dropping the row past the table's top or bottom edge.
 */
export function useRowReorder(uriKey: () => string, rows: Readonly<Ref<AdminRecord[] | undefined>>, canMove: (record: AdminRecord) => boolean, paging?: ReorderPaging) {
    const draggingId = ref<string | number | null>(null);
    const isSaving = ref(false);
    /** How far the dragged row is from where it started, in pixels. */
    const dragOffset = ref(0);
    /** How far each passed row slides to make room, in pixels, by key. */
    const shifts = ref<Record<string, number>>({});
    /** The pages a dragged row can be dropped on, beyond the table's top and bottom edges, while a drag lasts. */
    const dropPages = ref<{ previous: number | null; next: number | null } | null>(null);
    /** The page the pointer is over now: 1 below the last row, -1 above the first. */
    const pageTarget = ref<1 | -1 | null>(null);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const ids = (): (string | number)[] => (rows.value ?? []).map((record) => record.id);

    /** Put the rows in the given order of keys. */
    function arrange(order: (string | number)[]): void {
        const current = rows.value ?? [];

        rows.value?.splice(0, current.length, ...order.map((id) => current.find((record) => record.id === id)).filter((record): record is AdminRecord => record !== undefined));
    }

    /** Move one row by a number of places, within the page. */
    function shift(record: AdminRecord, by: number): boolean {
        const list = rows.value ?? [];
        const from = list.indexOf(record);
        const to = from + by;

        if (from < 0 || to < 0 || to >= list.length) {
            return false;
        }

        list.splice(from, 1);
        list.splice(to, 0, record);

        return true;
    }

    async function save(record: AdminRecord, before: (string | number)[]): Promise<void> {
        const after = ids();

        if (after.join('\u0000') === before.join('\u0000')) {
            return;
        }

        isSaving.value = true;

        try {
            await api.reorderRecords(uriKey(), after);
            showNotice(t('reorder_saved', { title: record.title, position: String(after.indexOf(record.id) + 1) }));
        } catch (error) {
            arrange(before);
            showNotice((error as ApiError).message, 'error');
        } finally {
            isSaving.value = false;
        }
    }

    /**
     * Follow the pointer from the handle. The row goes after every other row whose middle is above its own middle.
     *
     * The handle takes focus when pressed. The rows are measured once, when the drag starts. The pointer is followed on the window, and the whole page
     * shows the grabbing cursor, so it does not flicker as the pointer leaves the handle.
     */
    function startDrag(record: AdminRecord, event: PointerEvent): void {
        if (event.button !== 0) {
            return;
        }

        // Cancelling the press below keeps text from being selected, but also keeps the button from taking focus,
        // so it is focused here. Then the arrow keys work after a click or a drag.
        (event.currentTarget as HTMLElement).focus({ preventScroll: true });

        if (isSaving.value || !canMove(record)) {
            return;
        }

        const body = (event.currentTarget as HTMLElement).closest('tbody');
        const before = ids();
        const draggedIndex = before.indexOf(record.id);
        const boxes = before.map((_, index) => body?.rows[index]?.getBoundingClientRect());
        const draggedBox = boxes[draggedIndex];

        if (!draggedBox) {
            return;
        }

        const others = before.filter((id) => id !== record.id);
        const middles = before.map((_, index) => (boxes[index] ? boxes[index].top + boxes[index].height / 2 + window.scrollY : 0)).filter((_, index) => index !== draggedIndex);
        const draggedMiddle = draggedBox.top + draggedBox.height / 2 + window.scrollY;
        const draggedTop = draggedBox.top + window.scrollY;
        const firstTop = (boxes[0]?.top ?? draggedBox.top) + window.scrollY;
        const lastBottom = (boxes[boxes.length - 1]?.bottom ?? draggedBox.bottom) + window.scrollY;
        const startPointer = event.clientY + window.scrollY;
        const current = paging?.current() ?? 1;
        let order = before;

        event.preventDefault();
        draggingId.value = record.id;
        dragOffset.value = 0;
        shifts.value = {};
        pageTarget.value = null;
        dropPages.value = { previous: canMoveToPage(record, -1) ? current - 1 : null, next: canMoveToPage(record, 1) ? current + 1 : null };
        document.documentElement.classList.add('admin-reordering');

        const onMove = (moveEvent: PointerEvent): void => {
            const pointer = moveEvent.clientY + window.scrollY;

            // The row stays within the table, which would cut it off. Past an edge, the pointer picks another page.
            dragOffset.value = Math.min(Math.max(pointer - startPointer, firstTop - draggedTop), lastBottom - draggedTop - draggedBox.height);
            pageTarget.value = pointer > lastBottom && dropPages.value?.next ? 1 : pointer < firstTop && dropPages.value?.previous ? -1 : null;

            const place = middles.filter((middle) => middle < draggedMiddle + dragOffset.value).length;
            const next = [...others.slice(0, place), record.id, ...others.slice(place)];

            if (next.join('\u0000') === order.join('\u0000')) {
                return;
            }

            order = next;
            shifts.value = Object.fromEntries(others.map((id) => [String(id), Math.sign(next.indexOf(id) - before.indexOf(id)) * draggedBox.height]));
        };

        const onEnd = (): void => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onEnd);
            window.removeEventListener('pointercancel', onEnd);
            document.documentElement.classList.remove('admin-reordering');

            const target = pageTarget.value;

            pageTarget.value = null;
            dropPages.value = null;

            if (target !== null) {
                draggingId.value = null;
                dragOffset.value = 0;
                shifts.value = {};
                void moveToPage(record, target);

                return;
            }

            // The order and the cleared transforms apply in one render, so the rows land without moving again.
            arrange(order);
            draggingId.value = null;
            dragOffset.value = 0;
            shifts.value = {};
            // Moving the row in the page drops its focus, so the arrow keys work again only once it is back.
            void nextTick(() => document.querySelector<HTMLElement>(`[data-reorder-handle="${CSS.escape(String(record.id))}"]`)?.focus({ preventScroll: true }));
            void save(record, before);
        };

        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onEnd);
        window.addEventListener('pointercancel', onEnd);
    }

    /**
     * The transform of a row while one is dragged: the dragged row follows the pointer, and the others slide.
     */
    function rowStyle(record: AdminRecord): Record<string, string> | undefined {
        if (draggingId.value === null) {
            return undefined;
        }

        if (record.id === draggingId.value) {
            return { transform: `translateY(${dragOffset.value}px)`, position: 'relative', zIndex: '10' };
        }

        return { transform: `translateY(${shifts.value[String(record.id)] ?? 0}px)`, transition: reducedMotion.matches ? 'none' : 'transform 150ms ease' };
    }

    /**
     * Move the row one place up or down with the arrow keys, keeping the focus on its handle.
     */
    /** Whether there is a page in that direction to move the row to. */
    function canMoveToPage(record: AdminRecord, by: 1 | -1): boolean {
        if (!paging || !paging.canMove(record)) {
            return false;
        }

        const target = paging.current() + by;

        return target >= 1 && target <= paging.last();
    }

    /**
     * Move a row to the start of the next page, or the end of the previous one, then open that page with the focus on
     * the row's handle, so it can be moved on from there.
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
            const neighbours = (await api.records(uriKey(), query)).data;
            const neighbour = by === 1 ? neighbours[0] : neighbours[neighbours.length - 1];

            if (!neighbour) {
                return;
            }

            const others = ids().filter((id) => id !== record.id);

            await api.reorderRecords(uriKey(), by === 1 ? [...others, neighbour.id, record.id] : [record.id, neighbour.id, ...others]);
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

    async function onHandleKey(record: AdminRecord, event: KeyboardEvent): Promise<void> {
        const by = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;

        if (by === 0) {
            return;
        }

        event.preventDefault();

        if (isSaving.value || !canMove(record)) {
            return;
        }

        const before = ids();

        if (!shift(record, by)) {
            return;
        }

        await nextTick();
        document.querySelector<HTMLElement>(`[data-reorder-handle="${CSS.escape(String(record.id))}"]`)?.focus();
        await save(record, before);
    }

    return { draggingId, isSaving, dropPages, pageTarget, startDrag, onHandleKey, rowStyle, canMoveToPage, moveToPage };
}
