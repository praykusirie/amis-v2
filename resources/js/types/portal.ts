/** The portal's own shapes. Names, class and counts only: no marks, comments, contact details or dates of birth ever reach these pages. */
export interface PortalSwitcherChild {
    id: number;
    name: string;
}

export interface PortalChild extends PortalSwitcherChild {
    class: string | null;
    section: string | null;
    has_photo: boolean;
}

export interface PortalCard {
    uuid: string;
    term: string;
    published_on: string;
}

export interface PortalResultRow {
    subject: string;
    mark: number | string | null;
    grade: string | null;
}

export interface PortalResultTerm {
    id: number;
    label: string;
    rows: PortalResultRow[];
}

export interface PortalAttendanceSummary {
    present: number;
    late: number;
    absent: number;
    excused: number;
    total: number;
    /** Null when nothing is recorded: never an invented 0%. */
    rate: number | null;
}

export interface PortalAttendanceDay {
    date: string;
    status: 'present' | 'late' | 'absent' | 'excused';
}

export type PortalTab = '' | 'report-cards' | 'results' | 'attendance' | 'homework' | 'exams' | 'fees' | 'notices';

export interface PortalHomeworkFile {
    uuid: string;
    name: string;
    ext: string;
    size: number;
}

export interface PortalHomeworkPost {
    uuid: string;
    kind: 'homework' | 'worksheet';
    title: string;
    instructions: string | null;
    subject: string;
    due_date: string | null;
    /** Display only: overdue is before today, soon is within 2 days. */
    state: 'none' | 'overdue' | 'soon' | 'open';
    updated_on: string;
    files: PortalHomeworkFile[];
}
