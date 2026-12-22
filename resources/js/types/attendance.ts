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

export type DashboardView = 'day' | 'week' | 'month';

/** One class (day view) or one day (week and month views). */
export interface SnapshotRow {
    class_id: number | null;
    name: string;
    section: string | null;
    date?: string;
    students: number;
    present: number;
    absent: number;
    late: number;
    excused: number;
    not_recorded: number;
    pct_present: number | null;
    recorded_by?: string | null;
    updated_at?: string | null;
}

export interface SnapshotTotals {
    students: number;
    present: number;
    absent: number;
    late: number;
    excused: number;
    not_recorded: number;
    pct_present: number | null;
    rows: number;
}

export interface Snapshot {
    view: DashboardView;
    state: 'ready' | 'future' | 'no_term' | 'non_school';
    message: string | null;
    rows: SnapshotRow[];
    totals: SnapshotTotals;
}

export interface UnrecordedClass {
    class_id: number;
    name: string;
    section: string;
    days: number;
    latest: string[];
    includes_today: boolean;
}

export interface AbsentStudent {
    student_id: number;
    name: string;
    admission_number: string;
    class_name: string;
    days: number;
}

export interface DashboardAlerts {
    unrecorded: { total: number; classes: UnrecordedClass[] };
    absences: { total: number; days: string[]; students: AbsentStudent[] };
}

export interface DashboardPageProps {
    view: DashboardView;
    date: string;
    today: string;
    period: { from: string; to: string; label: string };
    snapshot?: Snapshot;
    alerts?: DashboardAlerts;
}

export interface HistoryRow {
    date: string;
    status: AttendanceStatus;
    note: string | null;
    class_name: string;
    recorded_by: string | null;
    updated_at: string | null;
}

export interface StudentHistory {
    student: { id: number; name: string; admission_number: string };
    summary: Record<AttendanceStatus | 'total', number>;
    rows: HistoryRow[];
    page: number;
    has_more: boolean;
    capped: boolean;
}

export interface HomeCard {
    key: string;
    label: string;
    value: string;
    hint: string;
    href: string;
    action: string;
}

export type TotalsSource = 'auto' | 'manual' | 'legacy';

export interface TotalsRow {
    student_id: number;
    name: string;
    admission_number: string;
    days_of_school: number | null;
    days_absent: number | null;
    days_of_school_source: TotalsSource | null;
    days_absent_source: TotalsSource | null;
    updated_by: string | null;
    updated_at: string | null;
}

export interface TermTotalsPageProps {
    classes: { id: number; name: string; section: string }[];
    terms: { id: number; name: string }[];
    class_id: number | null;
    term_id: number | null;
    state: 'ready' | 'no_class' | 'no_term' | 'no_students';
    message: string | null;
    rows: TotalsRow[];
    locked: boolean;
    can: { sync: boolean; edit: boolean; section: boolean };
    section: { id: number; name: string } | null;
}
