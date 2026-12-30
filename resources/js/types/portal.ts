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
