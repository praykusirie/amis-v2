/** Number cards for the three per-class teaching pages. Every figure comes from the rows already on the page. */

type Named = { name: string } | null | undefined;
type WithId = { id: number } | null | undefined;

function distinct(ids: Array<number | undefined>): number {
    return new Set(ids.filter((id): id is number => id !== undefined)).size;
}

/** The homeroom teacher(s) by name (null when nobody is assigned) and the number of assistants. */
export function classStaffKpis(staff: { role: string; user?: Named }[]): { homeroom: string | null; assistants: number } {
    const names = staff.filter((s) => s.role === 'homeroom' && s.user?.name).map((s) => s.user!.name);

    return { homeroom: names.length > 0 ? names.join(', ') : null, assistants: staff.filter((s) => s.role === 'assistant').length };
}

/** Assignments in the list, and how many different teachers and subjects they cover. */
export function assignmentKpis(rows: { user?: WithId; subject?: WithId }[]): { assignments: number; teachers: number; subjects: number } {
    return { assignments: rows.length, teachers: distinct(rows.map((r) => r.user?.id)), subjects: distinct(rows.map((r) => r.subject?.id)) };
}

/** Optional-subject enrolments in the list, and how many different pupils and subjects they cover. */
export function enrolmentKpis(rows: { student?: WithId; subject?: WithId }[]): { enrolments: number; students: number; subjects: number } {
    return { enrolments: rows.length, students: distinct(rows.map((r) => r.student?.id)), subjects: distinct(rows.map((r) => r.subject?.id)) };
}
