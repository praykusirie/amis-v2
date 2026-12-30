export interface Option {
    id: number;
    label: string;
    section_id?: number;
}

export interface PairGroup {
    classIds: number[];
    subjectIds: number[];
}

export interface Pair {
    class_id: number;
    subject_id: number;
    class_label: string;
    subject_label: string;
    section_id: number;
    exists: boolean;
}

export interface PairResult {
    pairs: Pair[];
    newCount: number;
    existingCount: number;
    /** Combinations left out because the subject and the class belong to different sections. */
    leftOut: number;
    sectionCount: number;
}

export const pairKey = (classId: number, subjectId: number): string => `${classId}:${subjectId}`;

export function toggleId(ids: number[], id: number): number[] {
    return ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id];
}

/** Ticks every id of a group when one is missing, or clears them all when every one is already ticked. */
export function toggleGroup(selected: number[], groupIds: number[]): number[] {
    const allIn = groupIds.length > 0 && groupIds.every((id) => selected.includes(id));

    return allIn ? selected.filter((id) => !groupIds.includes(id)) : [...selected, ...groupIds.filter((id) => !selected.includes(id))];
}

export function filterOptions<T extends Option>(options: T[], query: string): T[] {
    const q = query.trim().toLowerCase();

    return q === '' ? options : options.filter((o) => o.label.toLowerCase().includes(q));
}

/**
 * Turns the groups into one de-duplicated list of class and subject pairs. A subject is only paired with a class of its own
 * section, and pairs the person has taken out by hand are dropped. The server checks every pair again.
 */
export function buildPairs(
    groups: PairGroup[],
    classes: Option[],
    subjects: Option[],
    existing: Set<string>,
    removed: Set<string> = new Set(),
): PairResult {
    const classById = new Map(classes.map((c) => [c.id, c]));
    const subjectById = new Map(subjects.map((s) => [s.id, s]));
    const seen = new Set<string>();
    const pairs: Pair[] = [];
    let leftOut = 0;

    for (const group of groups) {
        for (const classId of group.classIds) {
            for (const subjectId of group.subjectIds) {
                const klass = classById.get(classId);
                const subject = subjectById.get(subjectId);
                const key = pairKey(classId, subjectId);
                if (!klass || !subject || seen.has(key)) {
                    continue;
                }
                seen.add(key);
                if (klass.section_id !== subject.section_id) {
                    leftOut++;
                    continue;
                }
                if (removed.has(key)) {
                    continue;
                }
                pairs.push({
                    class_id: classId,
                    subject_id: subjectId,
                    class_label: klass.label,
                    subject_label: subject.label,
                    section_id: klass.section_id ?? 0,
                    exists: existing.has(key),
                });
            }
        }
    }

    const existingCount = pairs.filter((p) => p.exists).length;

    return {
        pairs,
        newCount: pairs.length - existingCount,
        existingCount,
        leftOut,
        sectionCount: new Set(pairs.map((p) => p.section_id)).size,
    };
}

/**
 * The subjects a group may offer: only those of the sections its chosen classes belong to, because a subject can only be taught in a
 * class of its own section. With no class chosen yet, every subject is offered.
 */
export function subjectsForClasses<T extends Option>(subjects: T[], classIds: number[], classes: Option[]): T[] {
    const sections = new Set(classes.filter((c) => classIds.includes(c.id)).map((c) => c.section_id));

    return sections.size === 0 ? subjects : subjects.filter((s) => sections.has(s.section_id));
}
