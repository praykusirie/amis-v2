const SMALL_WORDS = new Set(['of', 'and', 'the']);

/** "head_of_primary" -> "Head of Primary". Never show raw role keys. */
export function roleLabel(key: string): string {
    return key
        .split('_')
        .filter(Boolean)
        .map((w, i) => (i > 0 && SMALL_WORDS.has(w) ? w : w.charAt(0).toUpperCase() + w.slice(1)))
        .join(' ');
}
