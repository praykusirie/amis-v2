/**
 * The state of the comment pages as plain functions, so the rules can be tested without a browser.
 * A comment never disappears from the screen: only the server's answer for that exact student replaces what was typed,
 * and a suggestion fills an empty box but replaces typed text only when the teacher asks for that row.
 */

export type CommentKind = 'class' | 'subject';

export interface CommentFields {
    class_teacher_notes: string;
    strengths: string;
    areas_for_improvement: string;
    auto_comment: string;
    comment_rule_id: number | null;
}

export type RowStatus = 'idle' | 'saved' | 'conflict' | 'error';

export interface CommentRow {
    studentId: number;
    fields: CommentFields;
    /** What the server holds, to tell what changed. */
    stored: CommentFields;
    version: number;
    status: RowStatus;
    message?: string;
    /** After a conflict: the version the server holds now. */
    theirVersion?: number;
}

export interface Limits {
    notes_min: number;
    notes_max: number;
    field_max: number;
}

/** What the server sends for one student: null when nothing is saved yet. */
export interface ServerCellData {
    version: number;
    class_teacher_notes: string | null;
    strengths: string | null;
    areas_for_improvement: string | null;
    auto_comment: string | null;
    comment_rule_id: number | null;
}

/** The server's answer to one sent cell. */
export interface ServerCommentCell {
    student_id: number;
    status: 'saved' | 'conflict' | 'rejected';
    version: number;
    message?: string;
    class_teacher_notes?: string | null;
    strengths?: string | null;
    areas_for_improvement?: string | null;
    auto_comment?: string | null;
}

export const BLANK: CommentFields = { class_teacher_notes: '', strengths: '', areas_for_improvement: '', auto_comment: '', comment_rule_id: null };

export function fromServer(cell: ServerCellData | null): CommentFields {
    return cell === null
        ? { ...BLANK }
        : {
              class_teacher_notes: cell.class_teacher_notes ?? '',
              strengths: cell.strengths ?? '',
              areas_for_improvement: cell.areas_for_improvement ?? '',
              auto_comment: cell.auto_comment ?? '',
              comment_rule_id: cell.comment_rule_id,
          };
}

export function initRows(students: { id: number; cell: ServerCellData | null }[]): Record<number, CommentRow> {
    return Object.fromEntries(
        students.map((s) => {
            const fields = fromServer(s.cell);

            return [s.id, { studentId: s.id, fields, stored: { ...fields }, version: s.cell?.version ?? 0, status: 'idle' as RowStatus }];
        }),
    );
}

const TEXT_FIELDS = ['class_teacher_notes', 'strengths', 'areas_for_improvement', 'auto_comment'] as const;

export function isDirty(row: CommentRow): boolean {
    return TEXT_FIELDS.some((f) => row.fields[f] !== row.stored[f]) || row.fields.comment_rule_id !== row.stored.comment_rule_id;
}

/** A plain-language problem with a row the teacher can fix, or null. Checked before sending, so a refusal is rare. */
export function problem(row: CommentRow, kind: CommentKind, limits: Limits): string | null {
    const f = row.fields;
    const long = TEXT_FIELDS.find((k) => k !== 'class_teacher_notes' && f[k].length > limits.field_max);
    if (long) {
        return `Keep each box to ${limits.field_max} characters or fewer.`;
    }
    if (kind === 'subject') {
        return [f.strengths, f.areas_for_improvement, f.auto_comment].every((t) => t.trim() === '') ? 'Write something in at least one box.' : null;
    }
    const length = f.class_teacher_notes.trim().length;
    if (length < limits.notes_min) {
        return length === 0 ? 'Write the class comment.' : `Write at least ${limits.notes_min} characters.`;
    }

    return length > limits.notes_max ? `Keep the comment to ${limits.notes_max} characters or fewer.` : null;
}

/** The changed rows that can be sent. One problem row holds everything back, because the save is all or nothing. */
export function readyToSend(rows: Record<number, CommentRow>, kind: CommentKind, limits: Limits) {
    const changed = Object.values(rows).filter(isDirty);
    const blocked = changed.filter((r) => problem(r, kind, limits) !== null);

    return { cells: blocked.length > 0 ? [] : changed, blocked, changed };
}

/** The cell the server expects: only the boxes this kind and level use. */
export function cellToSend(row: CommentRow, kind: CommentKind, level: 'primary' | 'secondary'): Record<string, unknown> {
    const f = row.fields;
    const base = { student_id: row.studentId, version: row.version, comment_rule_id: f.comment_rule_id };
    if (kind === 'subject') {
        return { ...base, strengths: f.strengths, areas_for_improvement: f.areas_for_improvement, auto_comment: f.auto_comment };
    }

    return level === 'primary'
        ? { ...base, class_teacher_notes: f.class_teacher_notes }
        : {
              ...base,
              class_teacher_notes: f.class_teacher_notes,
              strengths: f.strengths,
              areas_for_improvement: f.areas_for_improvement,
              auto_comment: f.auto_comment,
          };
}

/** Folds the server's answers into the rows. A saved row becomes the stored one; a conflict keeps what was typed. */
export function applyResults(rows: Record<number, CommentRow>, cells: ServerCommentCell[]): Record<number, CommentRow> {
    const next = { ...rows };
    for (const cell of cells) {
        const row = next[cell.student_id];
        if (!row) {
            continue;
        }
        if (cell.status === 'saved') {
            next[cell.student_id] = { ...row, version: cell.version, stored: { ...row.fields }, status: 'saved', message: undefined };
        } else if (cell.status === 'conflict') {
            next[cell.student_id] = {
                ...row,
                status: 'conflict',
                message: 'Someone else saved a comment for this student after you opened the page.',
                theirVersion: cell.version,
            };
        } else {
            next[cell.student_id] = { ...row, status: 'error', message: cell.message ?? 'This comment was not saved.' };
        }
    }

    return next;
}

/** "Keep mine" after a conflict: send the typed text again on top of the version the server holds now. */
export function keepMine(row: CommentRow): CommentRow {
    return { ...row, version: row.theirVersion ?? row.version, theirVersion: undefined, status: 'idle', message: undefined };
}

export interface Suggestion {
    grade: string | null;
    rule_id: number | null;
    text: string | null;
}

/** Which box a suggestion goes into: the class comment of primary, otherwise the generated comment. */
export function suggestionField(kind: CommentKind, level: 'primary' | 'secondary'): 'class_teacher_notes' | 'auto_comment' {
    return kind === 'class' && level === 'primary' ? 'class_teacher_notes' : 'auto_comment';
}

/** Puts a suggestion in a box. `onlyEmpty` leaves typed text alone; a single row's "Use suggestion" replaces it. */
export function applySuggestion(
    row: CommentRow,
    suggestion: Suggestion | undefined,
    field: 'class_teacher_notes' | 'auto_comment',
    onlyEmpty: boolean,
): CommentRow {
    if (!suggestion?.text || (onlyEmpty && row.fields[field].trim() !== '')) {
        return row;
    }

    return {
        ...row,
        fields: { ...row.fields, [field]: suggestion.text, comment_rule_id: suggestion.rule_id },
        status: row.status === 'saved' ? 'idle' : row.status,
    };
}
