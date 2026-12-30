export type CountField = 'class_staff_count' | 'teacher_assignments_count' | 'student_subjects_count';

type Counted = Partial<Record<CountField, number>>;

/** The count a class shows in its row; a class the server sent no count for shows 0. */
export function countOf(c: Counted, field: CountField): number {
    return c[field] ?? 0;
}

/** "none" counts the classes with nothing yet; "total" adds the counts up. Only the classes shown are counted. */
export function overviewFigure(classes: Counted[], field: CountField, kind: 'none' | 'total'): number {
    return kind === 'none' ? classes.filter((c) => countOf(c, field) === 0).length : classes.reduce((sum, c) => sum + countOf(c, field), 0);
}
