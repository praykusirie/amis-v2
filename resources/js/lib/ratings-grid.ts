/**
 * The state of a ratings grid (CPA criteria and skill competencies), as a pure reducer so it can be tested without a browser.
 * The rule it protects is the marks grid's: a chosen level never disappears from the screen. Only the server's
 * answer for that exact cell, or the teacher choosing "take theirs", replaces what was chosen.
 * There is no typing and no rounding: a cell holds one option id, and "not rated" is null, never a default level.
 */
import { cellKey, type CellStatus, type FailureKind } from '@/lib/marks-grid';

export { cellKey };

export interface TheirRating {
    option: number | null;
    version: number;
    by?: string | null;
    at?: string | null;
}

export interface RatingCell {
    /** What the page shows: the chosen option, or null for "not rated". */
    option: number | null;
    stored: number | null;
    version: number;
    status: CellStatus;
    message?: string;
    theirs?: TheirRating;
}

export interface RatingsState {
    cells: Record<string, RatingCell>;
    /** Cells in the request on its way. Only one request is sent at a time. */
    inFlight: string[] | null;
    /** The term ended, or the page opened read-only. Chosen levels stay visible and are never sent. */
    locked: boolean;
}

/** A server answer names its column as a criterion (CPA) or a competency (skills). */
export interface ServerRating {
    student_id: number;
    criterion_id?: number;
    competency_id?: number;
    status: 'saved' | 'rejected' | 'conflict' | 'cleared';
    option_id: number | null;
    version: number;
    message?: string;
    by?: string | null;
    at?: string | null;
}

export type RatingsAction =
    | { type: 'choose'; key: string; option: number }
    | { type: 'sendStart'; keys: string[] }
    | { type: 'sendResult'; results: ServerRating[] }
    | { type: 'sendFailed'; kind: FailureKind; message: string }
    | { type: 'retry' }
    | { type: 'keepMine'; key: string }
    | { type: 'takeTheirs'; key: string }
    | { type: 'cleared'; results: ServerRating[] }
    | { type: 'clearFailed' };

export function initRatings(
    cells: { studentId: number; criterionId: number; option: number | null; version: number }[],
    editable: boolean,
): RatingsState {
    return {
        cells: Object.fromEntries(
            cells.map((c) => [
                cellKey(c.studentId, c.criterionId),
                { option: c.option, stored: c.option, version: c.version, status: 'idle' as CellStatus },
            ]),
        ),
        inFlight: null,
        locked: !editable,
    };
}

const columnOf = (r: ServerRating) => r.criterion_id ?? r.competency_id ?? 0;

function patch(state: RatingsState, key: string, change: Partial<RatingCell>): RatingsState {
    const cell = state.cells[key];

    return cell ? { ...state, cells: { ...state.cells, [key]: { ...cell, ...change } } } : state;
}

function result(state: RatingsState, r: ServerRating): RatingsState {
    const key = cellKey(r.student_id, columnOf(r));
    const cell = state.cells[key];
    if (!cell) {
        return state;
    }
    // Chosen again while this save was on its way: keep the new choice, move only the server's side.
    const rechosen = cell.status === 'dirty';

    if (r.status === 'saved') {
        const next = { stored: r.option_id, version: r.version, message: undefined, theirs: undefined };

        return patch(state, key, rechosen && cell.option !== r.option_id ? { ...next } : { ...next, option: r.option_id, status: 'saved' });
    }
    if (r.status === 'conflict') {
        return patch(state, key, { status: 'conflict', theirs: { option: r.option_id, version: r.version, by: r.by, at: r.at }, message: undefined });
    }

    return patch(state, key, rechosen ? { message: r.message } : { status: 'error', message: r.message ?? 'The rating was not saved.' });
}

export function ratingsReducer(state: RatingsState, action: RatingsAction): RatingsState {
    switch (action.type) {
        case 'choose': {
            const cell = state.cells[action.key];
            if (!cell || state.locked) {
                return state;
            }

            return patch(state, action.key, {
                option: action.option,
                status: action.option === cell.stored && cell.status !== 'saving' ? 'idle' : 'dirty',
                message: undefined,
            });
        }
        case 'sendStart': {
            let next: RatingsState = { ...state, inFlight: action.keys };
            for (const key of action.keys) {
                next = patch(next, key, { status: 'saving', message: undefined });
            }

            return next;
        }
        case 'sendResult':
            return action.results.reduce(result, { ...state, inFlight: null });
        case 'cleared': {
            let next: RatingsState = { ...state, inFlight: null };
            for (const r of action.results) {
                const key = cellKey(r.student_id, columnOf(r));
                const chosen = state.cells[key]?.status === 'dirty';
                next = patch(
                    next,
                    key,
                    chosen
                        ? { stored: r.option_id, version: r.version }
                        : { option: r.option_id, stored: r.option_id, version: r.version, status: 'idle', message: undefined, theirs: undefined },
                );
            }

            return next;
        }
        case 'clearFailed': {
            let next: RatingsState = { ...state, inFlight: null };
            for (const [key, cell] of Object.entries(state.cells)) {
                if (cell.status === 'saving') {
                    next = patch(next, key, { status: 'idle', option: cell.stored });
                }
            }

            return next;
        }
        case 'sendFailed': {
            const lock = action.kind === 'locked';
            const status: CellStatus = lock ? 'locked' : action.kind === 'offline' ? 'offline' : action.kind === 'signin' ? 'signin' : 'error';
            let next: RatingsState = { ...state, inFlight: null, locked: state.locked || lock };
            for (const [key, cell] of Object.entries(state.cells)) {
                if (cell.status === 'saving' || (lock && cell.status === 'dirty')) {
                    next = patch(next, key, { status, message: action.message });
                }
            }

            return next;
        }
        case 'retry': {
            let next = state;
            for (const [key, cell] of Object.entries(state.cells)) {
                if (cell.status === 'offline' || cell.status === 'signin') {
                    next = patch(next, key, { status: 'dirty', message: undefined });
                }
            }

            return next;
        }
        case 'keepMine': {
            const theirs = state.cells[action.key]?.theirs;

            return theirs ? patch(state, action.key, { stored: theirs.option, version: theirs.version, status: 'dirty', theirs: undefined }) : state;
        }
        case 'takeTheirs': {
            const theirs = state.cells[action.key]?.theirs;

            return theirs
                ? patch(state, action.key, {
                      option: theirs.option,
                      stored: theirs.option,
                      version: theirs.version,
                      status: 'idle',
                      theirs: undefined,
                  })
                : state;
        }
    }
}

/** Cells waiting to go out, in grid order. Nothing while a request is on its way or the page is locked. */
export function pendingKeys(state: RatingsState): string[] {
    if (state.inFlight !== null || state.locked) {
        return [];
    }

    return Object.entries(state.cells)
        .filter(([, c]) => c.status === 'dirty')
        .map(([key]) => key);
}

export function cellsToSend(state: RatingsState, keys: string[], column: 'criterion_id' | 'competency_id' = 'criterion_id') {
    return keys.map((key) => {
        const [student, id] = key.split(':').map(Number);

        return { student_id: student, [column]: id, option_id: state.cells[key].option, version: state.cells[key].version };
    });
}

/** Anything chosen that the server has not confirmed: the page warns before it is left. */
export const hasUnsaved = (state: RatingsState) => Object.values(state.cells).some((c) => c.status !== 'idle' && c.status !== 'saved');
