export interface Versioned {
    section_id: number;
    name: string;
    version: number;
}

/** Only the newest version of each scale (same section and name). Order is kept. */
export function latestVersions<T extends Versioned>(items: T[]): T[] {
    const newest = new Map<string, number>();
    for (const item of items) {
        const key = `${item.section_id}|${item.name}`;
        newest.set(key, Math.max(newest.get(key) ?? 0, item.version));
    }

    return items.filter((item) => item.version === newest.get(`${item.section_id}|${item.name}`));
}
