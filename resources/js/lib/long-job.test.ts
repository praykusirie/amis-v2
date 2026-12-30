import { describe, expect, it } from 'vitest';
import { TAKES_A_MINUTE, exportsBusyLine, progressLine, rowsSoFar } from './long-job';

describe('rowsSoFar', () => {
    it('adds up what the job reported', () => {
        expect(rowsSoFar({ new: 10, update: 5, error: 2 })).toBe(17);
    });

    it('is zero for nothing reported yet', () => {
        expect(rowsSoFar(null)).toBe(0);
        expect(rowsSoFar(undefined)).toBe(0);
        expect(rowsSoFar({})).toBe(0);
    });

    it('ignores values that are not real numbers', () => {
        expect(rowsSoFar({ a: 4, b: Number.NaN, c: Number.POSITIVE_INFINITY, d: '3' as unknown as number })).toBe(4);
    });
});

describe('progressLine', () => {
    it('says nothing until the job has reported something', () => {
        expect(progressLine(null)).toBeNull();
        expect(progressLine({ new: 0 })).toBeNull();
    });

    it('uses singular and plural and thousands separators', () => {
        expect(progressLine({ new: 1 })).toBe('1 row processed so far.');
        expect(progressLine({ new: 1200, update: 34 })).toBe('1,234 rows processed so far.');
    });
});

describe('exportsBusyLine', () => {
    it('names the number of files and says leaving is fine, without repeating the minute sentence', () => {
        expect(exportsBusyLine(1)).toContain('Preparing 1 file.');
        expect(exportsBusyLine(3)).toContain('Preparing 3 files.');
        expect(exportsBusyLine(2)).not.toContain(TAKES_A_MINUTE);
        expect(exportsBusyLine(2)).toContain('You can leave this page');
    });
});
