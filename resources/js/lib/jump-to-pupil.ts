export type JumpPupil = { id: number; name: string; admission_number: string };

/** The most pupils the jump list offers at once. */
export const JUMP_LIMIT = 6;

/**
 * The pupils a typed search finds: every word typed must appear in the name or the admission number,
 * in any case. Nothing typed finds nothing, so the list stays closed until someone types.
 */
export function findPupils<T extends JumpPupil>(pupils: T[], query: string, limit: number = JUMP_LIMIT): T[] {
    const words = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length === 0) {
        return [];
    }

    return pupils
        .filter((p) => {
            const haystack = `${p.name} ${p.admission_number}`.toLowerCase();

            return words.every((w) => haystack.includes(w));
        })
        .slice(0, limit);
}
