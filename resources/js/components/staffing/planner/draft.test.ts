import { describe, expect, it } from 'vitest';
import { draftFrom } from '@/components/staffing/planner/draft';

describe('draftFrom', () => {
    it('gives positions and Sections with the same id different keys, in the order saved', () => {
        const { rows } = draftFrom({
            positions: [
                { id: 1, callsign: 'EKCH_TWR', frequency: '118.105', section: null, note: null, sort: 1, shifts: [] },
            ],
            sections: [
                { id: 1, label: 'Tower', sort: 0 },
                { id: 2, label: 'Approach', sort: 2 },
            ],
            roster: [],
        });

        expect(rows.map((row) => (row.kind === 'section' ? row.label : row.callsign))).toEqual([
            'Tower',
            'EKCH_TWR',
            'Approach',
        ]);
        expect(new Set(rows.map((row) => row.key)).size).toBe(3);
    });
});
