export interface SearchHit {
    id: number;
    name: string;
    detail: string;
    href: string;
    /** Students and staff only: a plain flag, the file path is never sent. */
    has_photo?: boolean;
}

export interface SearchResults {
    students: SearchHit[];
    staff: SearchHit[];
    classes: SearchHit[];
}

export const MIN_SEARCH_LENGTH = 2;

export const EMPTY_RESULTS: SearchResults = { students: [], staff: [], classes: [] };

/** The server ignores shorter queries, so the box does not ask. */
export function canSearch(query: string): boolean {
    return query.trim().length >= MIN_SEARCH_LENGTH;
}

export function totalHits(results: SearchResults): number {
    return results.students.length + results.staff.length + results.classes.length;
}

/** Only the groups that have hits, in the order they are shown. */
export function visibleGroups(results: SearchResults): { key: keyof SearchResults; label: string; hits: SearchHit[] }[] {
    const groups: { key: keyof SearchResults; label: string }[] = [
        { key: 'students', label: 'Students' },
        { key: 'staff', label: 'Staff' },
        { key: 'classes', label: 'Classes' },
    ];

    return groups.filter((g) => results[g.key].length > 0).map((g) => ({ ...g, hits: results[g.key] }));
}

/** "/" or Ctrl/Cmd+K opens the box, unless the person is typing somewhere. */
export function isSearchShortcut(event: {
    key: string;
    metaKey: boolean;
    ctrlKey: boolean;
    target: { tagName?: string; isContentEditable?: boolean } | null;
}): boolean {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        return true;
    }
    if (event.key !== '/' || event.metaKey || event.ctrlKey) {
        return false;
    }
    const tag = (event.target?.tagName ?? '').toUpperCase();

    return !(tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target?.isContentEditable);
}
