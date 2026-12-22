export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';

export interface ServerRow {
    student_id: number;
    status: AttendanceStatus | null;
    note: string | null;
    version: number;
    recorded_by: string | null;
    updated_at: string | null;
}

export interface RegisterRow extends ServerRow {
    name: string;
    admission_number: string;
}

export interface TrashEntry {
    id: number;
    date: string;
    cleared_by: string | null;
    cleared_at: string;
    days_left: number;
    counts: Partial<Record<AttendanceStatus, number>>;
}

export interface RegisterPageProps {
    today: string;
    date: string;
    classes: { id: number; name: string; section: string }[];
    class_id: number | null;
    state: 'ready' | 'no_class' | 'no_term' | 'non_school' | 'future' | 'no_students';
    message: string | null;
    term: { id: number; name: string } | null;
    rows: RegisterRow[];
    can: { record: boolean; correct: boolean; restore: boolean };
    trash: TrashEntry[];
    locked: boolean;
}

export interface ClosureRow {
    id: number;
    start_date: string;
    end_date: string;
    reason: string;
}
