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
