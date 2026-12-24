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

export interface CardsProps {
    classes: CardOption[];
    terms: CardOption[];
    students: CardOption[];
    selected: { class_id: number | null; term_id: number | null; student_id: number | null };
    card: CardSummary | null;
}
