/**
 * The state of the marks grid, as a pure reducer so it can be tested without a browser.
 * The rule it protects: a typed mark never disappears from the screen. Only the server's
 * answer for that exact cell, or the teacher choosing "take theirs", replaces what was typed.
 */

export type CellStatus = 'idle' | 'editing' | 'dirty' | 'saving' | 'saved' | 'error' | 'conflict' | 'locked' | 'offline' | 'signin';

export interface Theirs {
    value: number | null;
    version: number;
    by?: string | null;
    at?: string | null;
}

export interface CellState {
    draft: string;
    stored: number | null;
    version: number;
    /** Marked absent by the class teacher; no typed value. Any saved or cleared answer ends it. */
    absent: boolean;
    status: CellStatus;
    message?: string;
    theirs?: Theirs;
}

export interface GridState {
    cells: Record<string, CellState>;
    /** Cells in the request on its way. Only one request is sent at a time. */
    inFlight: string[] | null;
    /** The term ended, or the grid opened read-only. Typed marks stay visible and are never sent. */
    locked: boolean;
}

export interface ServerCell {
    student_id: number;
    component_id: number;
    status: 'saved' | 'rejected' | 'conflict' | 'cleared';
    value: number | null;
    version: number;
    message?: string;
    by?: string | null;
    at?: string | null;
}

export type FailureKind = 'locked' | 'offline' | 'signin' | 'refused' | 'forbidden';

export type GridAction =
    | { type: 'edit'; key: string; draft: string }
    | { type: 'commit'; key: string }
    | { type: 'revert'; key: string }
    | { type: 'sendStart'; keys: string[] }
    | { type: 'sendResult'; results: ServerCell[] }
    | { type: 'sendFailed'; kind: FailureKind; message: string }
    | { type: 'retry' }
    | { type: 'keepMine'; key: string }
    | { type: 'takeTheirs'; key: string }
    | { type: 'cleared'; results: ServerCell[] }
    | { type: 'clearFailed' };

export const cellKey = (studentId: number, componentId: number) => `${studentId}:${componentId}`;

export const display = (value: number | null) => (value === null ? '' : String(value));

const RANGE = 'Marks must be numbers between 0 and 100, or blank.';

/** The same rule the server applies: checked as typed, never clamped, then rounded half up. */
export function parseMark(draft: string): { ok: true; value: number | null } | { ok: false; message: string } {
    const text = draft.trim();
    if (text === '') {
        return { ok: true, value: null };
    }
    // As PHP's is_numeric: plain decimals and exponents, not hex or text.
    const number = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test(text) ? Number(text) : NaN;
    if (!Number.isFinite(number) || number < 0 || number > 100) {
        return { ok: false, message: RANGE };
    }

    return { ok: true, value: Math.round(number) };
}

export function initGrid(
    cells: { studentId: number; componentId: number; value: number | null; version: number; absent?: boolean }[],
    editable: boolean,
): GridState {
    return {
        cells: Object.fromEntries(
            cells.map((c) => [
                cellKey(c.studentId, c.componentId),
                { draft: display(c.value), stored: c.value, version: c.version, absent: c.absent ?? false, status: 'idle' as CellStatus },
            ]),
        ),
        inFlight: null,
        locked: !editable,
    };
}

const BUSY: CellStatus[] = ['saving'];

function patch(state: GridState, key: string, change: Partial<CellState>): GridState {
    const cell = state.cells[key];

    return cell ? { ...state, cells: { ...state.cells, [key]: { ...cell, ...change } } } : state;
}

function result(state: GridState, r: ServerCell): GridState {
    const key = cellKey(r.student_id, r.component_id);
    const cell = state.cells[key];
    if (!cell) {
        return state;
    }
    // Typed again while this save was on its way: keep the new text, move only the server's side.
    const retyped = cell.status === 'editing' || cell.status === 'dirty';

    if (r.status === 'saved') {
        const next = { stored: r.value, version: r.version, absent: false, message: undefined, theirs: undefined };

        return patch(
            state,
            key,
            retyped
                ? { ...next, status: display(r.value) === cell.draft.trim() ? 'saved' : cell.status }
                : { ...next, draft: display(r.value), status: 'saved' },
        );
    }
    if (r.status === 'conflict') {
        return patch(state, key, { status: 'conflict', theirs: { value: r.value, version: r.version, by: r.by, at: r.at }, message: undefined });
    }

    // Retyped while this save was on its way: the new text is still waiting to go out, so only say what was wrong with the old one.
    return patch(state, key, retyped ? { message: r.message } : { status: 'error', message: r.message ?? RANGE });
}

export function gridReducer(state: GridState, action: GridAction): GridState {
    switch (action.type) {
        case 'edit': {
            const cell = state.cells[action.key];
            if (!cell || state.locked) {
                return state;
            }
            const same = action.draft.trim() === display(cell.stored);

            return patch(state, action.key, {
                draft: action.draft,
                status: BUSY.includes(cell.status) ? 'editing' : same ? 'idle' : 'editing',
                message: undefined,
            });
        }
        case 'revert': {
            // Esc: put back what was last saved. Nothing is sent; a cell that is saving or in conflict is left alone.
            const cell = state.cells[action.key];
            if (!cell || state.locked || !['editing', 'dirty', 'error'].includes(cell.status)) {
                return state;
            }

            return patch(state, action.key, { draft: display(cell.stored), status: 'idle', message: undefined });
        }
        case 'commit': {
            const cell = state.cells[action.key];
            if (!cell || state.locked || cell.status !== 'editing') {
                return state;
            }
            const parsed = parseMark(cell.draft);
            if (!parsed.ok) {
                return patch(state, action.key, { status: 'error', message: parsed.message });
            }
            if (parsed.value === null) {
                return cell.stored === null
                    ? patch(state, action.key, { status: 'idle', draft: '' })
                    : patch(state, action.key, {
                          status: 'error',
                          message: 'A blank does not remove a mark. Choose the cell and use "Clear this mark".',
                      });
            }

            return patch(state, action.key, {
                status: parsed.value === cell.stored ? 'idle' : 'dirty',
                draft: parsed.value === cell.stored ? display(cell.stored) : cell.draft,
            });
        }
        case 'sendStart': {
            let next: GridState = { ...state, inFlight: action.keys };
            for (const key of action.keys) {
                next = patch(next, key, { status: 'saving', message: undefined });
            }

            return next;
        }
        case 'sendResult': {
            const settled = action.results.reduce(result, { ...state, inFlight: null });

            return settled;
        }
        case 'cleared': {
            let next: GridState = { ...state, inFlight: null };
            for (const r of action.results) {
                const key = cellKey(r.student_id, r.component_id);
                // Typed while the clear was on its way: keep the new text and move only the server's side.
                const typed = state.cells[key]?.status === 'editing' || state.cells[key]?.status === 'dirty';
                next = patch(
                    next,
                    key,
                    typed
                        ? { stored: r.value, version: r.version, absent: false }
                        : {
                              draft: display(r.value),
                              stored: r.value,
                              version: r.version,
                              absent: false,
                              status: 'idle',
                              message: undefined,
                              theirs: undefined,
                          },
                );
            }

            return next;
        }
        case 'clearFailed': {
            let next: GridState = { ...state, inFlight: null };
            for (const [key, cell] of Object.entries(state.cells)) {
                if (cell.status === 'saving') {
                    next = patch(next, key, { status: 'idle', draft: display(cell.stored) });
                }
            }

            return next;
        }
        case 'sendFailed': {
            const lock = action.kind === 'locked';
            const status: CellStatus = lock ? 'locked' : action.kind === 'offline' ? 'offline' : action.kind === 'signin' ? 'signin' : 'error';
            let next: GridState = { ...state, inFlight: null, locked: state.locked || lock };
            for (const [key, cell] of Object.entries(state.cells)) {
                const waiting = cell.status === 'saving' || (lock && (cell.status === 'dirty' || cell.status === 'editing'));
                if (waiting) {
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

            return theirs ? patch(state, action.key, { stored: theirs.value, version: theirs.version, status: 'dirty', theirs: undefined }) : state;
        }
        case 'takeTheirs': {
            const theirs = state.cells[action.key]?.theirs;

            return theirs
                ? patch(state, action.key, {
                      draft: display(theirs.value),
                      stored: theirs.value,
                      version: theirs.version,
                      status: 'idle',
                      theirs: undefined,
                  })
                : state;
        }
    }
}

/** Cells waiting to go out, in grid order. Nothing while a request is on its way or the grid is locked. */
export function pendingKeys(state: GridState): string[] {
    if (state.inFlight !== null || state.locked) {
        return [];
    }

    return Object.entries(state.cells)
        .filter(([, c]) => c.status === 'dirty')
        .map(([key]) => key);
}

export function cellsToSend(state: GridState, keys: string[]) {
    return keys.map((key) => {
        const [student, component] = key.split(':').map(Number);

        return { student_id: student, component_id: component, value: state.cells[key].draft.trim(), version: state.cells[key].version };
    });
}

/** Anything typed that the server has not confirmed: the page warns before it is left. */
export const hasUnsaved = (state: GridState) => Object.values(state.cells).some((c) => c.status !== 'idle' && c.status !== 'saved');

export const isReadOnly = (state: GridState) => state.locked;
