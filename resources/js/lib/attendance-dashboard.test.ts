import { describe, expect, it } from 'vitest';
import { canGoForward, dashboardUrl, formatPct, shiftDate } from './attendance-dashboard';

describe('shiftDate', () => {
    it('moves a day and skips the weekend', () => {
        expect(shiftDate('day', '2027-02-10', -1)).toBe('2027-02-09');
        expect(shiftDate('day', '2027-02-12', 1)).toBe('2027-02-15');
        expect(shiftDate('day', '2027-02-15', -1)).toBe('2027-02-12');
    });
    it('moves a week and a month', () => {
        expect(shiftDate('week', '2027-02-10', -1)).toBe('2027-02-03');
        expect(shiftDate('month', '2027-02-10', 1)).toBe('2027-03-01');
        expect(shiftDate('month', '2027-01-20', -1)).toBe('2026-12-01');
    });
});

describe('canGoForward', () => {
    it('stops at today', () => {
        expect(canGoForward('day', '2027-02-10', '2027-02-10')).toBe(false);
        expect(canGoForward('day', '2027-02-09', '2027-02-10')).toBe(true);
        expect(canGoForward('month', '2027-02-10', '2027-02-10')).toBe(false);
        expect(canGoForward('month', '2027-01-10', '2027-02-10')).toBe(true);
        expect(canGoForward('week', '2027-02-10', '2027-02-10')).toBe(false);
        expect(canGoForward('week', '2027-02-05', '2027-02-10')).toBe(true);
    });
});

describe('format', () => {
    it('shows a dash when there are no students', () => {
        expect(formatPct(null)).toBe('—');
        expect(formatPct(40)).toBe('40%');
        expect(dashboardUrl('week', '2027-02-10')).toBe('/attendance/dashboard?view=week&date=2027-02-10');
    });
});
