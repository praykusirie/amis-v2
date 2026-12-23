import { describe, expect, it } from 'vitest';
import {
    applyResults,
    applySuggestion,
    cellToSend,
    initRows,
    isDirty,
    keepMine,
    problem,
    readyToSend,
    suggestionField,
    type CommentRow,
    type Limits,
    type ServerCellData,
} from './comment-grid';

const primary: Limits = { notes_min: 10, notes_max: 500, field_max: 500 };
const stored: ServerCellData = {
    version: 2,
    class_teacher_notes: 'A steady term overall.',
    strengths: null,
    areas_for_improvement: null,
    auto_comment: null,
    comment_rule_id: null,
};

function rows(): Record<number, CommentRow> {
    return initRows([
        { id: 1, cell: stored },
        { id: 2, cell: null },
    ]);
}

describe('comment grid state', () => {
    it('starts clean with the stored text and version', () => {
        const r = rows();
        expect([r[1].fields.class_teacher_notes, r[1].version, isDirty(r[1])]).toEqual(['A steady term overall.', 2, false]);
        expect([r[2].version, isDirty(r[2])]).toEqual([0, false]);
    });

    it('sends only changed rows, and none while one changed row has a problem (all or nothing)', () => {
        const r = rows();
        r[1] = { ...r[1], fields: { ...r[1].fields, class_teacher_notes: 'Much improved this term.' } };
        expect(readyToSend(r, 'class', primary).cells.map((c) => c.studentId)).toEqual([1]);

        r[2] = { ...r[2], fields: { ...r[2].fields, class_teacher_notes: 'Too short' } };
        const out = readyToSend(r, 'class', primary);
        expect(out.cells).toEqual([]);
        expect(out.blocked.map((c) => c.studentId)).toEqual([2]);
    });

    it('checks the limits of the level and what a subject comment needs', () => {
        const r = rows();
        const text = (t: string): CommentRow => ({ ...r[2], fields: { ...r[2].fields, class_teacher_notes: t } });
        expect(problem(text('a'.repeat(9)), 'class', primary)).toMatch(/at least 10/);
        expect(problem(text('a'.repeat(10)), 'class', primary)).toBeNull();
        expect(problem(text('a'.repeat(501)), 'class', primary)).toMatch(/500/);
        expect(problem(text('   '), 'class', primary)).toBe('Write the class comment.');
        expect(problem(r[2], 'subject', primary)).toMatch(/at least one box/);
        expect(problem({ ...r[2], fields: { ...r[2].fields, strengths: 'Careful.' } }, 'subject', primary)).toBeNull();
    });

    it('sends the boxes of the kind and level, with the version the page holds', () => {
        const r = rows();
        expect(Object.keys(cellToSend(r[1], 'class', 'primary')).sort()).toEqual(['class_teacher_notes', 'comment_rule_id', 'student_id', 'version']);
        expect(Object.keys(cellToSend(r[1], 'subject', 'secondary')).sort()).toEqual([
            'areas_for_improvement',
            'auto_comment',
            'comment_rule_id',
            'strengths',
            'student_id',
            'version',
        ]);
        expect(cellToSend(r[1], 'class', 'primary').version).toBe(2);
    });

    it('a saved answer makes the typed text the stored text; a conflict keeps what was typed', () => {
        const r = rows();
        r[1] = { ...r[1], fields: { ...r[1].fields, class_teacher_notes: 'Typed again here.' } };
        r[2] = { ...r[2], fields: { ...r[2].fields, class_teacher_notes: 'A first comment.' } };

        const next = applyResults(r, [
            { student_id: 1, status: 'saved', version: 3 },
            { student_id: 2, status: 'conflict', version: 5 },
        ]);

        expect([next[1].version, next[1].status, isDirty(next[1])]).toEqual([3, 'saved', false]);
        expect([next[2].fields.class_teacher_notes, next[2].status, next[2].version, next[2].theirVersion]).toEqual([
            'A first comment.',
            'conflict',
            0,
            5,
        ]);
        expect(isDirty(next[2])).toBe(true);
        expect(keepMine(next[2]).version).toBe(5);
    });

    it('a rejected cell shows the server message and keeps the text', () => {
        const r = rows();
        r[2] = { ...r[2], fields: { ...r[2].fields, strengths: 'x' } };

        const next = applyResults(r, [{ student_id: 2, status: 'rejected', version: 0, message: 'Nope.' }]);

        expect([next[2].status, next[2].message, next[2].fields.strengths]).toEqual(['error', 'Nope.', 'x']);
    });

    it('a suggestion fills an empty box but never replaces typed text unless asked', () => {
        const r = rows();
        const s = { grade: 'B', rule_id: 7, text: 'Amina earned B.' };
        const field = suggestionField('class', 'secondary');

        expect(field).toBe('auto_comment');
        expect(suggestionField('class', 'primary')).toBe('class_teacher_notes');
        expect(suggestionField('subject', 'secondary')).toBe('auto_comment');

        const filled = applySuggestion(r[2], s, field, true);
        expect([filled.fields.auto_comment, filled.fields.comment_rule_id]).toEqual(['Amina earned B.', 7]);

        const typed = { ...r[2], fields: { ...r[2].fields, auto_comment: 'My own words.' } };
        expect(applySuggestion(typed, s, field, true).fields.auto_comment).toBe('My own words.');
        expect(applySuggestion(typed, s, field, false).fields.auto_comment).toBe('Amina earned B.');
        expect(applySuggestion(r[2], { grade: null, rule_id: null, text: null }, field, true)).toBe(r[2]);
    });
});
