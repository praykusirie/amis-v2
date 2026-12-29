export interface CardOption {
    id: number;
    name: string;
    section?: string;
}

export interface CardSummary {
    id: number;
    version: number;
    state: 'queued' | 'rendering' | 'ready' | 'failed';
    provisional: boolean;
    template: string;
    printed_on: string;
    /** A plain sentence for a failed card. Never a name or a mark. */
    problem: string | null;
}

export type PupilCardState = 'none' | 'generating' | 'ready' | 'draft' | 'approved' | 'published' | 'reapproval' | 'failed';

export interface RunPupil {
    id: number;
    name: string;
    admission: string;
    state: PupilCardState;
    /** A plain sentence for a failed card. Never a mark or a comment. */
    problem: string | null;
}

export interface RunBatch {
    uuid: string;
    status: 'queued' | 'running' | 'done' | 'failed' | 'cancelled';
    active: boolean;
    stale: boolean;
    total: number;
    done: number;
    failed: number;
    pending: number;
    problem: string | null;
    zip_ready: boolean;
    zip_files: number;
    zip_drafts: number;
    zip_expires: string | null;
    updated: string;
}

export interface ClassRun {
    pupils: RunPupil[];
    /** 4c shape: `ready` also counts approved, published and re-approval pupils. The screen counts states from `pupils`. */
    counts: Record<'none' | 'generating' | 'ready' | 'draft' | 'failed' | 'total', number>;
    batch: RunBatch | null;
    term_open: boolean;
    section: { id: number; name: string };
    can_generate: boolean;
    can_section: boolean;
    can_manage_term: boolean;
    /** A leader with the whole class in scope: approve, publish, unpublish and withdraw for this class. */
    can_approve: boolean;
    can_approve_section: boolean;
    /** Shown to admins only. */
    term_reason: string | null;
}

export interface CardsProps {
    classes: CardOption[];
    terms: CardOption[];
    students: CardOption[];
    selected: { class_id: number | null; term_id: number | null; student_id: number | null };
    card: CardSummary | null;
    /** Deferred: absent while it loads, null when the class has no card term. */
    run?: ClassRun | null;
}

/** The numbers the server flashes after approve, publish, unpublish or withdraw (counts only). */
export interface ApprovalResult {
    approved?: number;
    remaining?: number;
    published?: number;
    changed?: number;
    skipped?: number | Record<string, number>;
}

export type ApprovalKind = 'approve' | 'publish' | 'unpublish' | 'withdraw';

export interface ParentChild {
    student_id: number;
    name: string;
    cards: { uuid: string; term: string; published_on: string }[];
}
