export interface SectionOption {
    id: number;
    name: string;
}

export interface SectionChange {
    added: SectionOption[];
    removed: SectionOption[];
}

/** What a draft changes compared with what the person holds now, in the order the sections are listed. */
export function sectionChange(options: SectionOption[], held: number[], draft: number[]): SectionChange {
    return {
        added: options.filter((o) => draft.includes(o.id) && !held.includes(o.id)),
        removed: options.filter((o) => held.includes(o.id) && !draft.includes(o.id)),
    };
}

export const hasSectionChange = (change: SectionChange) => change.added.length + change.removed.length > 0;

const names = (list: SectionOption[]) => list.map((o) => o.name).join(', ');

/** One plain sentence on what the person will see after the change. Says so when nothing changes. */
export function sectionsSentence(personName: string, change: SectionChange, draft: number[]): string {
    if (!hasSectionChange(change)) return `Nothing changes for ${personName}.`;
    if (draft.length === 0) return `After this change ${personName} will have no section and will see no students, classes or marks.`;

    const parts: string[] = [];
    if (change.added.length > 0) parts.push(`${personName} will start to see students, classes and marks in: ${names(change.added)}.`);
    if (change.removed.length > 0) parts.push(`${personName} will no longer see students, classes or marks in: ${names(change.removed)}.`);

    return `After this change ${parts.join(' ')}`;
}

/** Toggle one section in the draft, keeping the list order stable. */
export function toggleSection(options: SectionOption[], draft: number[], id: number, on: boolean): number[] {
    return options.filter((o) => (o.id === id ? on : draft.includes(o.id))).map((o) => o.id);
}
