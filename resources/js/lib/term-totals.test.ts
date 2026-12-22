import { describe, expect, it } from 'vitest';
import { changedFields, formatDays } from './term-totals';

describe('formatDays', () => {
    it('prints a zero as 0 and a blank as nothing', () => {
        expect(formatDays(0)).toBe('0');
        expect(formatDays(12)).toBe('12');
        expect(formatDays(null)).toBe('');
    });
});

describe('changedFields', () => {
    const row = { days_of_school: 60, days_absent: 2 };
    it('sends only what changed', () => {
        expect(changedFields(row, { days_of_school: '60', days_absent: '3' })).toEqual({ days_absent: 3 });
        expect(changedFields(row, { days_of_school: '', days_absent: '' })).toEqual({});
    });
    it('keeps a typed zero', () => {
        expect(changedFields(row, { days_of_school: '', days_absent: '0' })).toEqual({ days_absent: 0 });
    });
    it('fills a blank stored number', () => {
        expect(changedFields({ days_of_school: null, days_absent: null }, { days_of_school: '55', days_absent: '' })).toEqual({ days_of_school: 55 });
    });
});
