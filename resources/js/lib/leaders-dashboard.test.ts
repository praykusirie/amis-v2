import { describe, expect, it } from 'vitest';
import { barPercent, presentHint, presentValue, weekdayLabel } from './leaders-dashboard';

const ready = { pct: 33, present: 1, students: 3, not_recorded: 1, state: 'ready', message: null };

describe('leaders dashboard helpers', () => {
    it('reads a weekday from the calendar date', () => {
        expect(weekdayLabel('2027-02-10')).toBe('Wed');
        expect(weekdayLabel('2027-02-08')).toBe('Mon');
    });

    it('shows a dash, never 0%, when there is no percent', () => {
        expect(presentValue({ ...ready, pct: null, state: 'no_term' })).toBe('—');
        expect(presentValue(null)).toBe('—');
        expect(presentValue(ready)).toBe('33%');
    });

    it('words the note from counts or from the server sentence', () => {
        expect(presentHint(ready)).toBe('1 of 3 present; 1 not recorded yet.');
        expect(presentHint({ ...ready, pct: null, state: 'no_term', message: 'No open term for this date.' })).toBe('No open term for this date.');
        expect(presentHint(null)).toBe('Attendance is not available to your role.');
    });

    it('scales a bar against the largest group', () => {
        expect(barPercent(5, 10)).toBe(50);
        expect(barPercent(0, 0)).toBe(0);
    });
});
