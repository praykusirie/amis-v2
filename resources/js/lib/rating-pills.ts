/** The shape of one level of a rating scale, as the server sends it. Only id and label are used here. */
export type PillOption = { id: number; label: string };

export type PillTone = 'low' | 'mid' | 'meet' | 'high' | 'plain';

export type Pill<T extends PillOption> = {
    /** The option exactly as the server stored it: the id saved is always this option's id. */
    option: T;
    short: string;
    tone: PillTone;
    /** True for the lowest level: it carries a mark so it never depends on colour alone. */
    lowest: boolean;
};

/** Level of each known name, lowest first. Names that are not here keep the server's order. */
const RANK: Record<string, number> = {
    'needs improvement': 0,
    emerging: 0,
    developing: 1,
    proficient: 2,
    secure: 2,
    'meeting expectations': 2,
    'exceeding expectations': 3,
};

const SHORT: Record<string, string> = {
    'needs improvement': 'NI',
    emerging: 'Em',
    developing: 'Dev',
    proficient: 'Pro',
    secure: 'Sec',
    'meeting expectations': 'Meet',
    'exceeding expectations': 'Exc',
};

const key = (label: string) => label.trim().toLowerCase();

/** A short label for the pill; an unknown name shows its first word, cut to six letters. */
export function shortLabel(label: string): string {
    return SHORT[key(label)] ?? (label.trim().split(/\s+/)[0] ?? label).slice(0, 6);
}

function toneOf(label: string, position: number, count: number): PillTone {
    switch (key(label)) {
        case 'needs improvement':
        case 'emerging':
            return 'low';
        case 'developing':
            return 'mid';
        case 'meeting expectations':
            return 'meet';
        case 'proficient':
        case 'secure':
        case 'exceeding expectations':
            return 'high';
    }

    if (count < 2) {
        return 'plain';
    }

    return position === 0 ? 'low' : position === count - 1 ? 'high' : 'mid';
}

/**
 * The pills for a scale, lowest level first, as teachers know them from the Apps Script.
 * Only the display order changes: every pill keeps its option untouched, so the id that
 * is saved is the one the server sent. A scale with a name we do not know keeps the server's order.
 */
export function pillsFor<T extends PillOption>(options: T[]): Pill<T>[] {
    const known = options.every((o) => key(o.label) in RANK);
    const ordered = known
        ? options
              .map((o, i) => ({ o, i }))
              .sort((a, b) => RANK[key(a.o.label)] - RANK[key(b.o.label)] || a.i - b.i)
              .map((x) => x.o)
        : options;

    return ordered.map((option, position) => ({
        option,
        short: shortLabel(option.label),
        tone: toneOf(option.label, position, ordered.length),
        lowest: position === 0 && ordered.length > 1 && known,
    }));
}

/** The pill an arrow key moves to; null for a key that is not an arrow. Moves stop at the ends. */
export function arrowTarget(keyName: string, index: number, count: number): number | null {
    switch (keyName) {
        case 'ArrowRight':
        case 'ArrowDown':
            return Math.min(index + 1, count - 1);
        case 'ArrowLeft':
        case 'ArrowUp':
            return Math.max(index - 1, 0);
        case 'Home':
            return 0;
        case 'End':
            return count - 1;
        default:
            return null;
    }
}
