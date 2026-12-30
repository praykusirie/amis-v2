import { describe, expect, it } from 'vitest';
import { BUSY_DELAY_MS, isClickable, liveMessage, phaseFor } from './button-phase';

describe('phaseFor', () => {
    it('is idle when nothing is happening', () => {
        expect(phaseFor({ loading: false, succeeded: false, delayElapsed: false })).toBe('idle');
        expect(phaseFor({ loading: false, succeeded: false, delayElapsed: true })).toBe('idle');
    });

    it('stays "pending" (normal look, already disabled) until the delay has passed, then turns busy', () => {
        expect(phaseFor({ loading: true, succeeded: false, delayElapsed: false })).toBe('pending');
        expect(phaseFor({ loading: true, succeeded: false, delayElapsed: true })).toBe('busy');
    });

    it('shows success only when the work is over', () => {
        expect(phaseFor({ loading: false, succeeded: true, delayElapsed: false })).toBe('success');
        expect(phaseFor({ loading: true, succeeded: true, delayElapsed: true })).toBe('busy');
    });

    it('waits 300 ms before showing the crest', () => {
        expect(BUSY_DELAY_MS).toBe(300);
    });
});

describe('isClickable', () => {
    it('refuses a second click while working', () => {
        expect(isClickable('idle')).toBe(true);
        expect(isClickable('success')).toBe(true);
        expect(isClickable('pending')).toBe(false);
        expect(isClickable('busy')).toBe(false);
    });
});

describe('liveMessage', () => {
    it('announces the busy and success words, and is silent otherwise', () => {
        expect(liveMessage('idle', 'Saving…', 'Saved')).toBe('');
        expect(liveMessage('pending', 'Saving…', 'Saved')).toBe('Saving…');
        expect(liveMessage('busy', 'Creating…', 'Saved')).toBe('Creating…');
        expect(liveMessage('success', 'Saving…', 'Done')).toBe('Done');
    });
});
