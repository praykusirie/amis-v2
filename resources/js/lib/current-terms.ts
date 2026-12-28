export interface CurrentTerm {
    level: string;
    label: string;
}

const LEVEL_NAMES: Record<string, string> = { primary: 'Primary', secondary: 'Secondary' };

/** Text for the top bar. One label when all levels share a term, else each level with its own. */
export function termChipText(terms: CurrentTerm[]): string | null {
    if (terms.length === 0) {
        return null;
    }
    if (new Set(terms.map((t) => t.label)).size === 1) {
        return terms[0].label;
    }

    return terms.map((t) => `${LEVEL_NAMES[t.level] ?? t.level}: ${t.label}`).join(' · ');
}
