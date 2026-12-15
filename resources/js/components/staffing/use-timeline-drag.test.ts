import { describe, expect, it } from 'vitest';
import type { TimelineItem } from '@/components/staffing/timeline';
import { clash } from '@/components/staffing/use-timeline-drag';

// Anna on position 1 from 0 to 60, Ben on position 2 from 0 to 60.
const items: TimelineItem[] = [
    { id: 1, rowId: 1, start: 0, end: 60, label: 'Anna', group: 100 },
    { id: 2, rowId: 2, start: 0, end: 60, label: 'Ben', group: 200 },
];

describe('clash', () => {
    it('refuses a span that overlaps another on the same row', () => {
        expect(clash(items, 1, 30, 90)).toBe('row');
    });

    it('refuses a controller on two rows at once', () => {
        expect(clash(items, 3, 30, 90, { group: 100 })).toBe('group');
    });

    it('lets a controller work another row once their first span ends', () => {
        expect(clash(items, 3, 60, 120, { group: 100 })).toBeNull();
    });

    it('lets different controllers work different rows at once', () => {
        expect(clash(items, 3, 0, 60, { group: 300 })).toBeNull();
    });

    it('does not count the item being moved against itself', () => {
        expect(clash(items, 1, 15, 45, items[0])).toBeNull();
        expect(clash(items, 3, 15, 45, items[0])).toBeNull();
    });
});
