import { describe, expect, it } from 'vitest';
import { latestVersions } from './scale-versions';

const scale = (id: number, section_id: number, name: string, version: number) => ({ id, section_id, name, version });

describe('latestVersions', () => {
    it('keeps only the newest version of each scale', () => {
        const rows = [scale(1, 1, 'Primary', 1), scale(2, 1, 'Primary', 2), scale(3, 1, 'Primary', 3), scale(4, 2, 'IGCSE', 1)];
        expect(latestVersions(rows).map((r) => r.id)).toEqual([3, 4]);
    });

    it('treats the same name in another section as a different scale', () => {
        const rows = [scale(1, 1, 'Main', 1), scale(2, 2, 'Main', 1), scale(3, 2, 'Main', 2)];
        expect(latestVersions(rows).map((r) => r.id)).toEqual([1, 3]);
    });

    it('returns an empty list for no scales', () => {
        expect(latestVersions([])).toEqual([]);
    });
});
