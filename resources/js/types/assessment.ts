export type ResultType = 'weighted_components' | 'mean_of_available' | 'ratings_only';
export type EntryKind = 'numeric' | 'cpa' | 'skill';

export interface GradeScale {
    id: number;
    section_id: number;
    name: string;
    version: number;
    bands?: { id: number; label: string; min_score: string; descriptor: string | null }[];
}

export interface RatingScale {
    id: number;
    section_id: number;
    name: string;
    version: number;
    options?: { id: number; label: string; description: string | null; legend: string | null }[];
}

export interface SchemeVersion {
    id: number;
    version: number;
    grade_scale_id: number | null;
    rating_scale_id: number | null;
    missing_policy: 'zero' | 'skip' | null;
    components?: {
        id: number;
        key: string;
        label: string;
        group_key: string | null;
        weight: string | null;
        sort: number;
        opens_window: string | null;
    }[];
    report_subjects?: { subject_id: number; sort: number; subject?: { id: number; name: string } }[];
    grade_scale?: GradeScale | null;
    rating_scale?: RatingScale | null;
    scheme?: AssessmentScheme;
}

export interface AssessmentScheme {
    id: number;
    section_id: number;
    name: string;
    result_type: ResultType;
    versions?: SchemeVersion[];
    /** Year groups whose default this is. Sent by the schemes list only. */
    used_by?: string[];
}

export interface TermSchemeRow {
    year_group_id: number;
    year_group: string;
    section_id: number;
    kind: EntryKind;
    level_term_id: number | null;
    term: string | null;
    state: 'locked' | 'open' | 'unpinned' | 'no_default' | 'no_term';
    can_change: boolean;
    scheme: string | null;
    scheme_version_id: number | null;
    default_scheme_id: number | null;
}

export interface MarkColumn {
    id: number;
    key: string;
    label: string;
    group: string | null;
    /** False when this column's period is closed to the user: shown, not editable. */
    open: boolean;
    /** The highest mark a cell takes (the server's own limit). */
    max?: number;
    /** What this column counts for in the final mark, in percent. */
    weight?: number;
}

export interface MarkResult {
    final: number | null;
    grade: string | null;
    parts: Record<string, number>;
}

export interface MarkStudent {
    id: number;
    name: string;
    admission_number: string;
    /** Marks already saved, by column id. A column with no entry has no mark yet. */
    cells: Record<string, { value: number | null; version: number; absent?: boolean }>;
    result: MarkResult;
}

export interface MarkGridData {
    state: 'ready' | 'no_students' | 'no_scheme' | 'no_selection' | 'no_term';
    message: string | null;
    editable: boolean;
    columns: MarkColumn[];
    parts: { key: string; label: string }[];
    students: MarkStudent[];
}

export interface AbsenceColumn {
    id: number;
    key: string;
    label: string;
    open: boolean;
}

export interface AbsencePageProps {
    term: { id: number } | null;
    classes: { id: number; name: string }[];
    sheet: {
        state: 'ready' | 'no_students' | 'no_scheme';
        message: string | null;
        editable: boolean;
        columns: AbsenceColumn[];
        students: { id: number; name: string; admission_number: string; absent: Record<string, boolean> }[];
    } | null;
    selection: { class_id: number | null };
}

export interface MarksPageProps {
    terms: { id: number; name: string; current: boolean }[];
    term: { id: number; current: boolean } | null;
    classes: { id: number; name: string; subjects: { id: number; name: string }[] }[];
    /** Why the class list is empty; null when it is not. */
    classes_note: string | null;
    grid: MarkGridData;
    selection: { class_id: number | null; subject_id: number | null };
}

export interface CpaColumn {
    id: number;
    name: string;
    description: string | null;
}

export interface CpaOption {
    id: number;
    label: string;
    description: string | null;
}

export interface CpaStudent {
    id: number;
    name: string;
    admission_number: string;
    /** The pupil's report card is approved: this row cannot be changed until a head withdraws the approval. */
    locked?: boolean;
    /** Ratings already saved, by criterion id. A criterion with no entry is not rated yet. */
    cells: Record<string, { option_id: number | null; version: number }>;
}

export interface CpaGridData {
    state: 'ready' | 'no_students' | 'no_scheme' | 'no_selection' | 'no_term';
    message: string | null;
    editable: boolean;
    columns: CpaColumn[];
    options: CpaOption[];
    students: CpaStudent[];
}

export interface CpaPageProps {
    term: { id: number; current: boolean } | null;
    classes: { id: number; name: string; subjects: { id: number; name: string }[] }[];
    /** Why the class list is empty; null when it is not. */
    classes_note: string | null;
    grid: CpaGridData;
    selection: { class_id: number | null; subject_id: number | null };
}

export interface SkillCompetency {
    id: number;
    /** The printed text; the sheet's own name is the tooltip. */
    label: string;
    name: string;
}

export interface SkillCategory {
    id: number;
    name: string;
    competencies: SkillCompetency[];
}

export interface SkillStudent {
    id: number;
    name: string;
    admission_number: string;
    locked?: boolean;
    /** Ratings already saved, by competency id. A competency with no entry is not rated yet. */
    cells: Record<string, { option_id: number | null; version: number }>;
    /** Ratings kept from another scheme version in this term: not shown, only counted. */
    hidden_count: number;
}

export interface SkillGridData {
    state: 'ready' | 'no_students' | 'no_scheme' | 'no_selection' | 'no_term';
    message: string | null;
    editable: boolean;
    categories: SkillCategory[];
    options: (CpaOption & { legend: string | null })[];
    students: SkillStudent[];
}

export interface SkillPageProps {
    term: { id: number; current: boolean } | null;
    classes: { id: number; name: string }[];
    /** Why the class list is empty; null when it is not. */
    classes_note: string | null;
    grid: SkillGridData;
    selection: { class_id: number | null };
}

export interface ReleaseClassRow {
    class_id: number;
    name: string;
    pupils: number;
    pupils_with_marks: number;
    pupils_without_marks: number;
    subjects: number;
    results: number;
    frozen: number;
}

export interface ReleaseSectionRow {
    id: number;
    name: string;
    state: 'not_released' | 'freezing' | 'released' | 'withdrawn' | 'failed';
    release_id: number | null;
    released_at: string | null;
    withdrawn_at: string | null;
    withdraw_reason: string | null;
    classes: ReleaseClassRow[];
    totals: { pupils: number; pupils_without_marks: number; results: number; frozen: number; classes_with_marks: number };
    progress: { total: number; done: number; results: number } | null;
    /** Results of a released section that could not be frozen (shown to staff only). */
    not_frozen: number | null;
    can_retry: boolean;
    blocked: string | null;
    can_release: boolean;
    can_withdraw: boolean;
}

export interface ReleaseTermOption {
    id: number;
    label: string;
    status: 'open' | 'closed';
}

export interface CorrectionCell {
    component_id: number;
    label: string;
    value: number | null;
    version: number;
}

export interface CorrectionHistoryRow {
    version: number;
    at: string | null;
    by: string | null;
    reason: string | null;
    changes: { component_id: number; label: string; old: number | null; new: number }[];
    final: number | null;
    grade: string | null;
}

export interface CorrectionDetail {
    student: { id: number; name: string; admission_number: string | null; class: string };
    subject_id: number;
    cells: CorrectionCell[];
    history: CorrectionHistoryRow[];
    latest: CorrectionHistoryRow | null;
}

export interface CommentClassOption {
    id: number;
    name: string;
    level: 'primary' | 'secondary';
    /** Subject comment pages only: the subjects the user may comment on in this class. */
    subjects?: { id: number; name: string }[];
}

export interface CommentGridData {
    state: 'ready' | 'no_selection' | 'no_students';
    message: string | null;
    editable: boolean;
    level: 'primary' | 'secondary' | null;
    limits: { notes_min: number; notes_max: number; field_max: number } | null;
    students: {
        id: number;
        name: string;
        admission_number: string;
        locked?: boolean;
        cell: {
            version: number;
            class_teacher_notes: string | null;
            strengths: string | null;
            areas_for_improvement: string | null;
            auto_comment: string | null;
            comment_rule_id: number | null;
        } | null;
    }[];
}

export interface CommentPageProps {
    classes: CommentClassOption[];
    /** Why the class list is empty; null when it is not. */
    note: string | null;
    term: { id: number } | null;
    grid: CommentGridData;
    selection: { class_id: number | null; subject_id?: number | null };
}

export interface CommentRuleGrade {
    label: string;
    descriptor: string | null;
    rule: { id: number; template_text: string; is_active: boolean } | null;
}

export interface CommentRuleScale {
    id: number;
    name: string;
    version: number;
    section: string | null;
    grades: CommentRuleGrade[];
}
