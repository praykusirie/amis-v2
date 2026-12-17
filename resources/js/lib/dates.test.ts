import { describe, expect, it } from 'vitest';
import { formatDateTime } from './dates';

describe('formatDateTime', () => {
    it('shows a UTC window end as Dar es Salaam time, to the second', () => {
        expect(formatDateTime('2026-12-17T20:59:59.000000Z')).toBe('17 Dec 2026, 23:59:59');
        // One second later is the next day at school.
        expect(formatDateTime('2026-12-17T21:00:00.000000Z')).toBe('18 Dec 2026, 00:00:00');
        expect(formatDateTime(null)).toBe('—');
    });
});
