import { describe, expect, it } from 'vitest';
import { canRetryRun, runPercent } from './report-run';

const run = { active: false, stale: false, failed: 1, pending: 0, status: 'done' as const, zip_ready: true };

describe('runPercent', () => {
    it('counts made and failed cards as handled', () => {
        expect(runPercent({ total: 30, done: 14, failed: 1 })).toBe(50);
    });

    it('reads 0 for an empty class and never goes past 100', () => {
        expect(runPercent({ total: 0, done: 0, failed: 0 })).toBe(0);
        expect(runPercent({ total: 2, done: 3, failed: 0 })).toBe(100);
    });
});

describe('canRetryRun', () => {
    it('allows a finished run with a failed card', () => {
        expect(canRetryRun(run, true)).toBe(true);
    });

    it('refuses while the run is going, unless it has not moved for 10 minutes', () => {
        expect(canRetryRun({ ...run, active: true }, true)).toBe(false);
        expect(canRetryRun({ ...run, active: true, stale: true }, true)).toBe(true);
    });

    it('refuses with nothing to retry, no run, or no right to make cards', () => {
        expect(canRetryRun({ ...run, failed: 0 }, true)).toBe(false);
        expect(canRetryRun(null, true)).toBe(false);
        expect(canRetryRun(run, false)).toBe(false);
    });

    it('allows a stopped run with every card made but no zip', () => {
        expect(canRetryRun({ ...run, failed: 0, status: 'failed', zip_ready: false }, true)).toBe(true);
        expect(canRetryRun({ ...run, failed: 0, status: 'done', zip_ready: true }, true)).toBe(false);
    });
});
