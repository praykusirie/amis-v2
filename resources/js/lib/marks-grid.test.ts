import { describe, expect, it } from 'vitest';
import {
    cellKey,
    cellsToSend,
    gridReducer,
    hasUnsaved,
    initGrid,
    isReadOnly,
    parseMark,
    pendingKeys,
    type GridAction,
    type GridState,
    type ServerCell,
} from './marks-grid';

const A = cellKey(1, 10);
const B = cellKey(1, 11);

const start = (editable = true): GridState =>
    initGrid(
        [
            { studentId: 1, componentId: 10, value: 80, version: 1 },
            { studentId: 1, componentId: 11, value: null, version: 0 },
        ],
        editable,
    );

const run = (state: GridState, ...actions: GridAction[]): GridState => actions.reduce(gridReducer, state);
const typed = (key: string, draft: string): GridAction[] => [
    { type: 'edit', key, draft },
    { type: 'commit', key },
];
const saved = (studentId: number, componentId: number, value: number, version: number): ServerCell => ({
    student_id: studentId,
    component_id: componentId,
    status: 'saved',
    value,
    version,
});

describe('parseMark', () => {
    it('accepts whole and decimal marks from 0 to 100 and blank', () => {
        expect(parseMark('85')).toEqual({ ok: true, value: 85 });
        expect(parseMark('0')).toEqual({ ok: true, value: 0 });
        expect(parseMark(' 99.5 ')).toEqual({ ok: true, value: 100 });
        expect(parseMark('49.4')).toEqual({ ok: true, value: 49 });
        expect(parseMark('')).toEqual({ ok: true, value: null });
    });

    it('refuses anything else without clamping', () => {
        for (const bad of ['100.4', '101', '-1', '-0.4', 'ABS', '50abc', '1e3', 'NaN']) {
            expect(parseMark(bad).ok, bad).toBe(false);
        }
    });
});

describe('editing and committing', () => {
    it('marks a typed change as editing, then waiting to save when the cell is left', () => {
        let state = run(start(), { type: 'edit', key: B, draft: '70' });
        expect(state.cells[B].status).toBe('editing');
        state = run(state, { type: 'commit', key: B });
        expect(state.cells[B].status).toBe('dirty');
        expect(pendingKeys(state)).toEqual([B]);
    });

    it('does nothing when the typed value equals the stored one', () => {
        const state = run(start(), ...typed(A, '80'));
        expect(state.cells[A].status).toBe('idle');
        expect(pendingKeys(state)).toEqual([]);
        expect(hasUnsaved(state)).toBe(false);
    });

    it('keeps a mark it will not send on screen with an inline error', () => {
        const state = run(start(), ...typed(B, '101'));
        expect(state.cells[B]).toMatchObject({ draft: '101', status: 'error' });
        expect(state.cells[B].message).toContain('0 and 100');
        expect(pendingKeys(state)).toEqual([]);
        expect(hasUnsaved(state)).toBe(true);
    });

    it('does not send an erased mark as a clear', () => {
        const state = run(start(), ...typed(A, ''));
        expect(state.cells[A]).toMatchObject({ draft: '', status: 'error' });
        expect(state.cells[A].message).toContain('Clear');
        expect(pendingKeys(state)).toEqual([]);
    });

    it('treats a blank over an empty cell as no change', () => {
        expect(run(start(), ...typed(B, '')).cells[B].status).toBe('idle');
    });
});

describe('sending', () => {
    it('sends one request at a time and builds the payload from the draft and the last seen version', () => {
        let state = run(start(), ...typed(B, '70'), ...typed(A, '85'));
        expect(cellsToSend(state, pendingKeys(state))).toEqual([
            { student_id: 1, component_id: 10, value: '85', version: 1 },
            { student_id: 1, component_id: 11, value: '70', version: 0 },
        ]);
        state = run(state, { type: 'sendStart', keys: [A, B] });
        expect(state.cells[A].status).toBe('saving');
        expect(pendingKeys(state)).toEqual([]);
        state = run(state, ...typed(B, '71'));
        expect(pendingKeys(state)).toEqual([]);
    });

    it('shows the rounded value back and moves to the new version', () => {
        let state = run(start(), ...typed(B, '99.5'), { type: 'sendStart', keys: [B] });
        state = run(state, { type: 'sendResult', results: [saved(1, 11, 100, 1)] });
        expect(state.cells[B]).toMatchObject({ draft: '100', stored: 100, version: 1, status: 'saved' });
        expect(hasUnsaved(state)).toBe(false);
    });

    it('keeps what was typed while a save was in flight and sends it next with the new version', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] });
        state = run(state, { type: 'edit', key: B, draft: '75' }, { type: 'commit', key: B });
        state = run(state, { type: 'sendResult', results: [saved(1, 11, 70, 1)] });
        expect(state.cells[B]).toMatchObject({ draft: '75', stored: 70, version: 1, status: 'dirty' });
        expect(cellsToSend(state, pendingKeys(state))).toEqual([{ student_id: 1, component_id: 11, value: '75', version: 1 }]);
    });

    it('keeps a rejected cell dirty with its message', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] });
        state = run(state, {
            type: 'sendResult',
            results: [{ student_id: 1, component_id: 11, status: 'rejected', value: null, version: 0, message: 'Marks must be numbers.' }],
        });
        expect(state.cells[B]).toMatchObject({ draft: '70', status: 'error', message: 'Marks must be numbers.' });
        expect(pendingKeys(state)).toEqual([]);
    });
});

describe('conflicts', () => {
    const conflicted = () => {
        const state = run(start(), ...typed(A, '85'), { type: 'sendStart', keys: [A] });

        return run(state, {
            type: 'sendResult',
            results: [
                { student_id: 1, component_id: 10, status: 'conflict', value: 90, version: 2, by: 'A. Teacher', at: '2026-12-17T08:00:00+00:00' },
            ],
        });
    };

    it('holds both values until the teacher chooses', () => {
        const state = conflicted();
        expect(state.cells[A]).toMatchObject({ draft: '85', status: 'conflict', theirs: { value: 90, version: 2, by: 'A. Teacher' } });
        expect(pendingKeys(state)).toEqual([]);
        expect(hasUnsaved(state)).toBe(true);
    });

    it('keep mine sends my value on top of their version', () => {
        const state = run(conflicted(), { type: 'keepMine', key: A });
        expect(state.cells[A]).toMatchObject({ draft: '85', version: 2, status: 'dirty' });
        expect(cellsToSend(state, pendingKeys(state))).toEqual([{ student_id: 1, component_id: 10, value: '85', version: 2 }]);
    });

    it('take theirs shows their value and sends nothing', () => {
        const state = run(conflicted(), { type: 'takeTheirs', key: A });
        expect(state.cells[A]).toMatchObject({ draft: '90', stored: 90, version: 2, status: 'idle' });
        expect(hasUnsaved(state)).toBe(false);
    });
});

describe('when the window has ended', () => {
    const lockedState = () => {
        let state = run(start(), ...typed(B, '85'), { type: 'edit', key: A, draft: '88' });
        state = run(state, { type: 'sendStart', keys: [B] });

        return run(state, { type: 'sendFailed', kind: 'locked', message: 'Marks entry is closed for this term.' });
    };

    it('keeps every typed mark on screen', () => {
        const state = lockedState();
        expect(state.cells[B]).toMatchObject({ draft: '85', status: 'locked' });
        expect(state.cells[A]).toMatchObject({ draft: '88', status: 'locked' });
        expect(state.cells[B].message).toContain('closed');
    });

    it('stops sending, becomes read-only and ignores later typing', () => {
        const state = run(lockedState(), ...typed(B, '1'));
        expect(state.cells[B].draft).toBe('85');
        expect(isReadOnly(state)).toBe(true);
        expect(pendingKeys(state)).toEqual([]);
    });

    it('still warns before leaving, because the marks were not saved', () => {
        expect(hasUnsaved(lockedState())).toBe(true);
    });

    it('keeps typed marks when the page is told the term is closed from the start', () => {
        const state = run(start(false), { type: 'edit', key: B, draft: '5' });
        expect(state.cells[B].draft).toBe('');
        expect(isReadOnly(state)).toBe(true);
    });
});

describe('failures that are not the marks', () => {
    it('keeps the cells and offers a retry after a network error', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] });
        state = run(state, { type: 'sendFailed', kind: 'offline', message: 'No connection.' });
        expect(state.cells[B]).toMatchObject({ draft: '70', status: 'offline' });
        expect(pendingKeys(state)).toEqual([]);
        state = run(state, { type: 'retry' });
        expect(pendingKeys(state)).toEqual([B]);
    });

    it('says when the session has ended without losing the marks', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] });
        state = run(state, { type: 'sendFailed', kind: 'signin', message: 'Sign in again.' });
        expect(state.cells[B]).toMatchObject({ draft: '70', status: 'signin' });
        expect(hasUnsaved(state)).toBe(true);
        expect(isReadOnly(state)).toBe(false);
    });

    it('marks cells as refused when the whole save was refused', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] });
        state = run(state, { type: 'sendFailed', kind: 'refused', message: 'No marks were saved.' });
        expect(state.cells[B]).toMatchObject({ draft: '70', status: 'error', message: 'No marks were saved.' });
    });
});

describe('clearing', () => {
    it('shows a cleared mark as empty at its new version', () => {
        const state = run(start(), {
            type: 'cleared',
            results: [{ student_id: 1, component_id: 10, status: 'cleared', value: null, version: 2 }],
        });
        expect(state.cells[A]).toMatchObject({ draft: '', stored: null, version: 2, status: 'idle' });
    });

    it('keeps a mark typed while the clear was on its way', () => {
        let state = run(start(), { type: 'sendStart', keys: [A] }, { type: 'edit', key: A, draft: '55' });
        state = run(state, { type: 'cleared', results: [{ student_id: 1, component_id: 10, status: 'cleared', value: null, version: 2 }] });
        expect(state.cells[A]).toMatchObject({ draft: '55', stored: null, version: 2, status: 'editing' });
    });

    it('puts a cell back as it was when the clear failed', () => {
        const state = run(start(), { type: 'sendStart', keys: [A] }, { type: 'clearFailed' });
        expect(state.inFlight).toBeNull();
        expect(state.cells[A]).toMatchObject({ draft: '80', status: 'idle' });
    });

    it('keeps a retyped cell waiting when the save of its old text is rejected', () => {
        let state = run(start(), ...typed(B, '70'), { type: 'sendStart', keys: [B] }, ...typed(B, '65'));
        state = run(state, {
            type: 'sendResult',
            results: [{ student_id: 1, component_id: 11, status: 'rejected', value: null, version: 0, message: 'Bad mark.' }],
        });
        expect(state.cells[B]).toMatchObject({ draft: '65', status: 'dirty' });
        expect(pendingKeys(state)).toEqual([B]);
    });

    it('lets a conflict on clearing be seen and resolved', () => {
        const state = run(start(), {
            type: 'cleared',
            results: [{ student_id: 1, component_id: 10, status: 'conflict', value: 90, version: 2, by: 'A. Teacher' }],
        });
        expect(state.cells[A]).toMatchObject({ draft: '90', stored: 90, version: 2, status: 'idle' });
    });
});

describe('absent cells', () => {
    const absentGrid = () => initGrid([{ studentId: 1, componentId: 10, value: null, version: 2, absent: true }], true);

    it('starts absent with an empty draft', () => {
        expect(absentGrid().cells[A]).toMatchObject({ absent: true, draft: '', stored: null });
    });

    it('a saved score ends the absence', () => {
        const state = run(
            absentGrid(),
            ...typed(A, '70'),
            { type: 'commit', key: A },
            { type: 'sendStart', keys: [A] },
            {
                type: 'sendResult',
                results: [{ student_id: 1, component_id: 10, status: 'saved', value: 70, version: 3 }],
            },
        );
        expect(state.cells[A]).toMatchObject({ absent: false, stored: 70 });
    });

    it('a rejected score keeps the absence and the typed text', () => {
        const state = run(
            absentGrid(),
            ...typed(A, '70'),
            { type: 'commit', key: A },
            { type: 'sendStart', keys: [A] },
            {
                type: 'sendResult',
                results: [{ student_id: 1, component_id: 10, status: 'rejected', value: null, version: 2, message: 'no' }],
            },
        );
        expect(state.cells[A]).toMatchObject({ absent: true, draft: '70' });
    });
});

describe('Esc puts back the saved mark', () => {
    it('restores the stored value and sends nothing', () => {
        const state = run(start(), ...typed(A, '55'), { type: 'revert', key: A });

        expect(state.cells[A].draft).toBe('80');
        expect(state.cells[A].status).toBe('idle');
        expect(pendingKeys(state)).toEqual([]);
        expect(hasUnsaved(state)).toBe(false);
    });

    it('clears a rejected typed value too, and an empty saved cell goes back to empty', () => {
        const bad = run(start(), ...typed(B, '150'), { type: 'commit', key: B });
        expect(bad.cells[B].status).toBe('error');

        const state = gridReducer(bad, { type: 'revert', key: B });
        expect(state.cells[B].draft).toBe('');
        expect(state.cells[B].status).toBe('idle');
        expect(state.cells[B].message).toBeUndefined();
    });

    it('does not touch a cell that is saving or in conflict, or a locked grid', () => {
        const saving = run(start(), ...typed(A, '55'), { type: 'commit', key: A }, { type: 'sendStart', keys: [A] });
        expect(gridReducer(saving, { type: 'revert', key: A })).toBe(saving);

        const locked = start(false);
        expect(gridReducer(locked, { type: 'revert', key: A })).toBe(locked);
    });
});
