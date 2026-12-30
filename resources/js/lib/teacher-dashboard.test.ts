import { describe, expect, it } from 'vitest';
import { greetingFor, percentDone, workText } from './teacher-dashboard';

describe('teacher dashboard helpers', () => {
    it('gives a whole percent and never exceeds 100', () => {
        expect(percentDone({ filled: 1, expected: 3 })).toBe(33);
        expect(percentDone({ filled: 9, expected: 3 })).toBe(100);
    });

    it('returns null (a dash) when nothing is expected or there is no count', () => {
        expect(percentDone({ filled: 0, expected: 0 })).toBeNull();
        expect(percentDone(null)).toBeNull();
    });

    it('picks the greeting by hour', () => {
        expect(greetingFor(8)).toBe('Good morning');
        expect(greetingFor(13)).toBe('Good afternoon');
        expect(greetingFor(19)).toBe('Good evening');
    });

    it('words a count, or a dash when there is none', () => {
        expect(workText({ filled: 3, expected: 8 }, 'entered')).toBe('3 of 8 entered');
        expect(workText(null, 'entered')).toBe('—');
    });
});
