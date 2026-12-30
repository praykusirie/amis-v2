export interface WorkCount {
    filled: number;
    expected: number;
}

export interface TeacherClassRow {
    id: number;
    name: string;
    section: string;
    students: number;
    roles: string[];
    /** 'recorded' | 'to_record' | 'none', or null when this person does not take this class's register. */
    register: 'recorded' | 'to_record' | 'none' | null;
    marks: WorkCount | null;
    ratings: WorkCount | null;
    comments: WorkCount | null;
}

export interface TeacherTodo {
    key: string;
    label: string;
    hint: string;
    href: string;
    action: string;
}

export interface TeacherDashboardData {
    classes: TeacherClassRow[];
    totals: { registers: number; marks: number; ratings: number; comments: number; students: number };
    todo: TeacherTodo[];
    /** Marks and ratings entered across all classes, as the server counts them. */
    progress: { entered: number; expected: number } | null;
    actions: { key: string; label: string; href: string }[];
    roles: string[];
}

export interface LeadersPresent {
    pct: number | null;
    present: number;
    students: number;
    not_recorded: number;
    state: string;
    message: string | null;
}

export interface LeadersDashboardData {
    scope: string;
    cards: {
        present: LeadersPresent | null;
        unrecorded: number | null;
        cards_waiting: number | null;
        withdrawals: number | null;
    };
    sections: { code: string; name: string; students: number }[];
    week: { date: string; pct: number | null }[];
    todo: TeacherTodo[];
    actions: { key: string; label: string; href: string }[];
    roles: string[];
}
