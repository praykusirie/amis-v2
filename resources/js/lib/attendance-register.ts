import { type AttendanceStatus, type RegisterRow, type ServerRow } from '@/types/attendance';

/** What the person typed on one row since the page loaded. A row with no edit is untouched. */
export interface Edit {
    status: AttendanceStatus | null;
    note: string;
}
export type Edits = Record<number, Edit>;

export const STATUS_LABELS: Record<AttendanceStatus, string> = { present: 'Present', absent: 'Absent', late: 'Late', excused: 'Excused' };

/** A row is sent only when a status is chosen and it differs from what is stored. Rows left "not recorded" are never sent. */
export function isDirty(row: RegisterRow, edit: Edit | undefined): boolean {
    return edit !== undefined && edit.status !== null && (edit.status !== row.status || edit.note.trim() !== (row.note ?? ''));
}

export function dirtyRows(rows: RegisterRow[], edits: Edits): RegisterRow[] {
    return rows.filter((r) => isDirty(r, edits[r.student_id]));
}

export function payload(rows: RegisterRow[], edits: Edits): { student_id: number; status: AttendanceStatus; note: string | null; version: number }[] {
    return dirtyRows(rows, edits).map((r) => {
        const e = edits[r.student_id];

        return {
            student_id: r.student_id,
            status: e.status as AttendanceStatus,
            note: e.note.trim() === '' ? null : e.note.trim(),
            version: r.version,
        };
    });
}

/** "All present" fills only rows nobody has recorded or touched. It changes the screen, never the database: the person still presses Save. */
export function markAllPresent(rows: RegisterRow[], edits: Edits, editable: (row: RegisterRow) => boolean): Edits {
    const next = { ...edits };
    for (const r of rows) {
        if (r.status === null && (next[r.student_id]?.status ?? null) === null && editable(r)) {
            next[r.student_id] = { status: 'present', note: next[r.student_id]?.note ?? '' };
        }
    }

    return next;
}

/** Stored rows from the server replace the same students' rows; names stay. */
export function applyServer(rows: RegisterRow[], server: ServerRow[]): RegisterRow[] {
    const by = new Map(server.map((s) => [s.student_id, s]));

    return rows.map((r) => (by.has(r.student_id) ? { ...r, ...by.get(r.student_id)! } : r));
}

/** After a conflict the stale rows show what is stored, so their typed edits go; edits on other rows stay. */
export function dropEdits(edits: Edits, studentIds: number[]): Edits {
    const next = { ...edits };
    for (const id of studentIds) {
        delete next[id];
    }

    return next;
}

export function counts(rows: RegisterRow[], edits: Edits): Record<AttendanceStatus | 'none', number> {
    const out = { present: 0, absent: 0, late: 0, excused: 0, none: 0 };
    for (const r of rows) {
        out[edits[r.student_id]?.status ?? r.status ?? 'none'] += 1;
    }

    return out;
}

export type RegisterFilter = 'all' | AttendanceStatus | 'none';

/** Rows to show for a quick chip and a search box. A status the person just chose counts, saved or not. */
export function filterRows(rows: RegisterRow[], edits: Edits, filter: RegisterFilter, query: string): RegisterRow[] {
    const q = query.trim().toLowerCase();

    return rows.filter((r) => {
        const shown = edits[r.student_id]?.status ?? r.status ?? 'none';
        const matches = q === '' || r.name.toLowerCase().includes(q) || r.admission_number.toLowerCase().includes(q);

        return (filter === 'all' || shown === filter) && matches;
    });
}
