import { type RegisterRow } from '@/types/attendance';
import { describe, expect, it } from 'vitest';
import { applyServer, counts, dirtyRows, dropEdits, markAllPresent, payload } from './attendance-register';

const row = (id: number, status: RegisterRow['status'] = null, version = 0, note: string | null = null): RegisterRow => ({
    student_id: id,
    name: `S${id}`,
    admission_number: `A${id}`,
    status,
    note,
    version,
    recorded_by: null,
    updated_at: null,
});

describe('attendance register', () => {
    it('never sends a row left not recorded', () => {
        expect(payload([row(1), row(2)], {})).toEqual([]);
        expect(payload([row(1)], { 1: { status: null, note: 'x' } })).toEqual([]);
    });

    it('sends only changed rows, with the stored version', () => {
        const rows = [row(1, 'present', 3), row(2), row(3, 'absent', 1)];
        const edits = {
            1: { status: 'present' as const, note: '' },
            2: { status: 'late' as const, note: ' bus ' },
            3: { status: 'excused' as const, note: '' },
        };

        expect(payload(rows, edits)).toEqual([
            { student_id: 2, status: 'late', note: 'bus', version: 0 },
            { student_id: 3, status: 'excused', note: null, version: 1 },
        ]);
        expect(dirtyRows(rows, edits)).toHaveLength(2);
    });

    it('all present fills only untouched, unrecorded, editable rows and does not save', () => {
        const rows = [row(1), row(2, 'absent', 1), row(3), row(4)];
        const edits = markAllPresent(rows, { 3: { status: 'late', note: '' } }, (r) => r.student_id !== 4);

        expect(edits[1].status).toBe('present');
        expect(edits[2]).toBeUndefined();
        expect(edits[3].status).toBe('late');
        expect(edits[4]).toBeUndefined();
    });

    it('a conflict shows stored rows and drops only their edits', () => {
        const rows = applyServer([row(1), row(2)], [{ student_id: 1, status: 'absent', note: null, version: 2, recorded_by: 'T', updated_at: null }]);
        expect(rows[0]).toMatchObject({ status: 'absent', version: 2, name: 'S1' });
        expect(dropEdits({ 1: { status: 'present', note: '' }, 2: { status: 'late', note: '' } }, [1])).toEqual({ 2: { status: 'late', note: '' } });
    });

    it('counts typed edits over stored values', () => {
        expect(counts([row(1), row(2, 'absent', 1)], { 1: { status: 'present', note: '' } })).toEqual({
            present: 1,
            absent: 1,
            late: 0,
            excused: 0,
            none: 0,
        });
    });
});
