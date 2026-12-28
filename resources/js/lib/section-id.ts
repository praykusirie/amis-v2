/** Anchor id for a form section, from its title. */
export function sectionId(title: string): string {
    const slug = title
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    return `section-${slug || 'part'}`;
}

/** One id per title, in order, adding -2, -3 when a title repeats. */
export function uniqueSectionIds(titles: string[]): string[] {
    const seen = new Map<string, number>();

    return titles.map((t) => {
        const base = sectionId(t);
        const n = (seen.get(base) ?? 0) + 1;
        seen.set(base, n);

        return n === 1 ? base : `${base}-${n}`;
    });
}
