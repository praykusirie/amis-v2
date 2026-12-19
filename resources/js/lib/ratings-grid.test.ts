import { describe, expect, it } from 'vitest';
import {
    cellKey,
    cellsToSend,
    hasUnsaved,
    initRatings,
    pendingKeys,
    ratingsReducer,
    type RatingsAction,
    type RatingsState,
    type ServerRating,
} from './ratings-grid';

const A = cellKey(1, 10);
const B = cellKey(1, 11);

const start = (editable = true): RatingsState =>
    initRatings(
        [
            { studentId: 1, criterionId: 10, option: 7, version: 1 },
            { studentId: 1, criterionId: 11, option: null, version: 0 },
        ],
        editable,
    );

const run = (state: RatingsState, ...actions: RatingsAction[]) => actions.reduce(ratingsReducer, state);
const saved = (criterion: number, option: number | null, version: number): ServerRating => ({
    student_id: 1,
    criterion_id: criterion,
    status: 'saved',
    option_id: option,
    version,
});

describe('choosing', () => {
    it('shows the choice at once and queues it', () => {
        const state = run(start(), { type: 'choose', key: B, option: 8 });
        expect(state.cells[B]).toMatchObject({ option: 8, stored: null, status: 'dirty' });
        expect(pendingKeys(state)).toEqual([B]);
    });

    it('choosing the stored level again is no change', () => {
        const state = run(start(), { type: 'choose', key: A, option: 8 }, { type: 'choose', key: A, option: 7 });
        expect(state.cells[A].status).toBe('idle');
        expect(hasUnsaved(state)).toBe(false);
    });

    it('a locked page ignores choices and never sends', () => {
        const state = run(start(false), { type: 'choose', key: B, option: 8 });
        expect(state.cells[B]).toMatchObject({ option: null, status: 'idle' });
        expect(pendingKeys(state)).toEqual([]);
    });

    it('sends the version the page holds, with the option id', () => {
        const state = run(start(), { type: 'choose', key: A, option: 9 });
        expect(cellsToSend(state, [A])).toEqual([{ student_id: 1, criterion_id: 10, option_id: 9, version: 1 }]);
    });
});

describe('the server answers', () => {
    it('a saved answer settles the cell and takes the new version', () => {
        const state = run(
            start(),
            { type: 'choose', key: B, option: 8 },
            { type: 'sendStart', keys: [B] },
            { type: 'sendResult', results: [saved(11, 8, 1)] },
        );
        expect(state.cells[B]).toMatchObject({ option: 8, stored: 8, version: 1, status: 'saved' });
        expect(state.inFlight).toBeNull();
    });

    it('a level chosen while the save was on its way stays on screen and goes out next', () => {
        const state = run(
            start(),
            { type: 'choose', key: B, option: 8 },
            { type: 'sendStart', keys: [B] },
            { type: 'choose', key: B, option: 9 },
            { type: 'sendResult', results: [saved(11, 8, 1)] },
        );
        expect(state.cells[B]).toMatchObject({ option: 9, stored: 8, version: 1, status: 'dirty' });
        expect(pendingKeys(state)).toEqual([B]);
    });

    it('a rejected rating keeps the choice and says why', () => {
        const state = run(
            start(),
            { type: 'choose', key: B, option: 8 },
            { type: 'sendStart', keys: [B] },
            { type: 'sendResult', results: [{ student_id: 1, criterion_id: 11, status: 'rejected', option_id: null, version: 0, message: 'no' }] },
        );
        expect(state.cells[B]).toMatchObject({ option: 8, status: 'error', message: 'no' });
    });

    it('a conflict keeps mine, offers theirs, and keep mine goes out with their version', () => {
        let state = run(
            start(),
            { type: 'choose', key: A, option: 9 },
            { type: 'sendStart', keys: [A] },
            { type: 'sendResult', results: [{ student_id: 1, criterion_id: 10, status: 'conflict', option_id: 8, version: 4, by: 'Someone' }] },
        );
        expect(state.cells[A]).toMatchObject({ option: 9, status: 'conflict', theirs: { option: 8, version: 4 } });
        state = run(state, { type: 'keepMine', key: A });
        expect(cellsToSend(state, pendingKeys(state))).toEqual([{ student_id: 1, criterion_id: 10, option_id: 9, version: 4 }]);
    });

    it('take theirs shows their level and clears the conflict', () => {
        const state = run(
            start(),
            { type: 'choose', key: A, option: 9 },
            { type: 'sendStart', keys: [A] },
            { type: 'sendResult', results: [{ student_id: 1, criterion_id: 10, status: 'conflict', option_id: 8, version: 4 }] },
            { type: 'takeTheirs', key: A },
        );
        expect(state.cells[A]).toMatchObject({ option: 8, stored: 8, version: 4, status: 'idle' });
        expect(state.cells[A].theirs).toBeUndefined();
    });
});

describe('failures', () => {
    it('a locked answer keeps every choice on screen and stops sending', () => {
        const state = run(
            start(),
            { type: 'choose', key: B, option: 8 },
            { type: 'sendStart', keys: [B] },
            { type: 'sendFailed', kind: 'locked', message: 'closed' },
        );
        expect(state.locked).toBe(true);
        expect(state.cells[B]).toMatchObject({ option: 8, status: 'locked' });
        expect(pendingKeys(state)).toEqual([]);
    });

    it('offline keeps the choice and retry queues it again', () => {
        const state = run(
            start(),
            { type: 'choose', key: B, option: 8 },
            { type: 'sendStart', keys: [B] },
            { type: 'sendFailed', kind: 'offline', message: 'offline' },
            { type: 'retry' },
        );
        expect(state.cells[B]).toMatchObject({ option: 8, status: 'dirty' });
    });
});

describe('clearing', () => {
    it('a cleared answer is "not rated", never a default level', () => {
        const state = run(
            start(),
            { type: 'sendStart', keys: [A] },
            { type: 'cleared', results: [{ student_id: 1, criterion_id: 10, status: 'cleared', option_id: null, version: 2 }] },
        );
        expect(state.cells[A]).toMatchObject({ option: null, stored: null, version: 2, status: 'idle' });
    });

    it('a level chosen while the clear was on its way is kept', () => {
        const state = run(
            start(),
            { type: 'sendStart', keys: [A] },
            { type: 'choose', key: A, option: 9 },
            { type: 'cleared', results: [{ student_id: 1, criterion_id: 10, status: 'cleared', option_id: null, version: 2 }] },
        );
        expect(state.cells[A]).toMatchObject({ option: 9, stored: null, version: 2, status: 'dirty' });
    });

    it('a failed clear puts the stored level back', () => {
        const state = run(start(), { type: 'sendStart', keys: [A] }, { type: 'clearFailed' });
        expect(state.cells[A]).toMatchObject({ option: 7, status: 'idle' });
    });
});

describe('skill ratings (a competency instead of a criterion)', () => {
    it('keys a server answer by its competency and sends competency ids', () => {
        const state = ratingsReducer(initRatings([{ studentId: 1, criterionId: 40, option: null, version: 0 }], true), {
            type: 'choose',
            key: '1:40',
            option: 7,
        });
        expect(cellsToSend(state, ['1:40'], 'competency_id')).toEqual([{ student_id: 1, competency_id: 40, option_id: 7, version: 0 }]);

        const sent = ratingsReducer(state, { type: 'sendStart', keys: ['1:40'] });
        const done = ratingsReducer(sent, {
            type: 'sendResult',
            results: [{ student_id: 1, competency_id: 40, status: 'saved', option_id: 7, version: 1 }],
        });
        expect(done.cells['1:40']).toMatchObject({ stored: 7, version: 1, status: 'saved' });
    });
});
