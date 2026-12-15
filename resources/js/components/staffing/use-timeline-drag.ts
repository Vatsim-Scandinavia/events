import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import type { TimelineItem } from '@/components/staffing/timeline';

export type Drag = {
    kind: 'create' | 'move' | 'resize-start' | 'resize-end';
    item?: TimelineItem;
    rowId: number;
    origin: number;
    start: number;
    end: number;
    moved: boolean;
};

export const SNAP = 15;

export type Clash = 'row' | 'group';

/**
 * Why a span can't go on a row: it would overlap another item on that row, or another item of the
 * same group (the same controller) on any row, as StaffingPlan refuses both. Null when it fits.
 * The item being changed, if any, doesn't count against itself.
 */
export function clash(
    items: TimelineItem[],
    rowId: number,
    start: number,
    end: number,
    moving?: { id?: number; group?: number },
): Clash | null {
    const overlapping = items.filter((item) => item.id !== moving?.id && item.start < end && item.end > start);

    if (overlapping.some((item) => item.rowId === rowId)) {
        return 'row';
    }

    return moving?.group !== undefined && overlapping.some((item) => item.group === moving.group) ? 'group' : null;
}

// What to say when a span is refused for a clash. `label` names who the item is, e.g. the controller.
export const clashMessage = (kind: Clash, noun: string, label: string) =>
    kind === 'group'
        ? `That would put ${label} on two positions at once.`
        : `That would overlap another ${noun} on the same position.`;

type Options = {
    noun: string;
    duration: number;
    items: TimelineItem[];
    readOnly: boolean;
    allowRowChange: boolean;
    onCreate?: (rowId: number, start: number, end: number) => void;
    onChange?: (item: TimelineItem, rowId: number, start: number, end: number) => void;
    // Called with a message when a drag ends somewhere it can't, e.g. on top of another item.
    onReject: (message: string) => void;
};

// Drawing, moving and resizing spans with the pointer. Times snap to SNAP minutes, measured
// against the element trackRef points at.
export function useTimelineDrag({
    noun,
    duration,
    items,
    readOnly,
    allowRowChange,
    onCreate,
    onChange,
    onReject,
}: Options) {
    const trackRef = useRef<HTMLDivElement>(null);
    const [drag, setDrag] = useState<Drag | null>(null);
    const dragRef = useRef<Drag | null>(null);
    dragRef.current = drag;

    function minuteAt(clientX: number) {
        const rect = trackRef.current!.getBoundingClientRect();
        const raw = ((clientX - rect.left) / rect.width) * duration;

        return Math.min(duration, Math.max(0, Math.round(raw / SNAP) * SNAP));
    }

    function rowAt(clientX: number, clientY: number, fallback: number) {
        const element = document.elementFromPoint(clientX, clientY)?.closest<HTMLElement>('[data-timeline-row]');

        return element ? Number(element.dataset.timelineRow) : fallback;
    }

    useEffect(() => {
        if (!drag) {
            return;
        }

        function move(event: PointerEvent) {
            const current = dragRef.current!;
            const minute = minuteAt(event.clientX);
            const next = {
                ...current,
                moved: current.moved || minute !== current.origin,
            };

            if (current.kind === 'create') {
                next.start = Math.min(current.origin, minute);
                next.end = Math.max(current.origin, minute);
            } else if (current.kind === 'move') {
                const item = current.item!;
                const length = item.end - item.start;
                next.start = Math.min(duration - length, Math.max(0, item.start + minute - current.origin));
                next.end = next.start + length;
                next.rowId = allowRowChange ? rowAt(event.clientX, event.clientY, current.rowId) : current.rowId;
                next.moved = next.moved || next.rowId !== item.rowId;
            } else if (current.kind === 'resize-start') {
                next.start = Math.min(current.item!.end - SNAP, minute);
            } else {
                next.end = Math.max(current.item!.start + SNAP, minute);
            }

            setDrag(next);
        }

        function up() {
            const current = dragRef.current!;
            setDrag(null);

            // A click on an empty stretch adds an hour, cut short by the next span or the end.
            if (current.kind === 'create' && !current.moved) {
                const next = Math.min(
                    duration,
                    ...items
                        .filter((item) => item.rowId === current.rowId && item.start >= current.origin)
                        .map((item) => item.start),
                );
                current.start = Math.min(current.origin, duration - SNAP);
                current.end = Math.min(current.start + 60, next);
                current.moved = true;
            }

            if (!current.moved) {
                return;
            }

            const clashed = clash(items, current.rowId, current.start, current.end, current.item);

            if (current.end - current.start < SNAP || clashed) {
                onReject(
                    current.kind === 'create'
                        ? `There’s no room for a ${noun} there; it would overlap another one.`
                        : clashMessage(clashed ?? 'row', noun, current.item?.label ?? ''),
                );

                return;
            }

            if (current.kind === 'create') {
                onCreate?.(current.rowId, current.start, current.end);
            } else if (current.item) {
                const { item } = current;

                if (item.rowId !== current.rowId || item.start !== current.start || item.end !== current.end) {
                    onChange?.(item, current.rowId, current.start, current.end);
                }
            }
        }

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up, { once: true });

        return () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', up);
        };
        // The listeners only need re-binding when a drag starts or ends.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [drag !== null]);

    function begin(event: ReactPointerEvent, kind: Drag['kind'], rowId: number, item?: TimelineItem) {
        event.stopPropagation();

        if (readOnly || event.button !== 0 || item?.locked) {
            return;
        }

        event.preventDefault();
        const minute = minuteAt(event.clientX);
        setDrag({
            kind,
            item,
            rowId,
            origin: minute,
            start: item?.start ?? minute,
            end: item?.end ?? minute,
            moved: false,
        });
    }

    return { trackRef, drag, begin, minuteAt };
}
