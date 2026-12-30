import { describe, expect, it } from 'vitest';
import {
    START_SHOW_MS,
    START_SHOW_REDUCED_MS,
    START_STORAGE_KEY,
    forgetStart,
    readStart,
    rememberStart,
    shouldShowStart,
    startDuration,
} from './start-screen';

function fakeStorage(initial: Record<string, string> = {}) {
    const data = { ...initial };

    return {
        data,
        getItem: (k: string) => (k in data ? data[k] : null),
        setItem: (k: string, v: string) => {
            data[k] = v;
        },
        removeItem: (k: string) => {
            delete data[k];
        },
    };
}

describe('shouldShowStart', () => {
    it('shows the first time for a signed-in person', () => {
        expect(shouldShowStart({ userId: 7, stored: null, pathname: '/dashboard' })).toBe(true);
    });

    it('does not show again for the same person in the same tab', () => {
        expect(shouldShowStart({ userId: 7, stored: '7', pathname: '/dashboard' })).toBe(false);
    });

    it('shows again when another person signs in in the same tab', () => {
        expect(shouldShowStart({ userId: 8, stored: '7', pathname: '/dashboard' })).toBe(true);
    });

    it('never shows without a signed-in person', () => {
        expect(shouldShowStart({ userId: null, stored: null, pathname: '/dashboard' })).toBe(false);
        expect(shouldShowStart({ userId: undefined, stored: null, pathname: '/dashboard' })).toBe(false);
    });

    it('never shows on the daily data-entry pages', () => {
        for (const path of ['/assessment/marks', '/assessment/cpa', '/assessment/skills', '/attendance/register/12']) {
            expect(shouldShowStart({ userId: 7, stored: null, pathname: path })).toBe(false);
        }
    });

    it('is switched off by the kill switch', () => {
        expect(shouldShowStart({ enabled: false, userId: 7, stored: null, pathname: '/dashboard' })).toBe(false);
    });
});

describe('startDuration', () => {
    it('is shorter when the person asks for reduced motion', () => {
        expect(startDuration(false)).toBe(START_SHOW_MS);
        expect(startDuration(true)).toBe(START_SHOW_REDUCED_MS);
        expect(START_SHOW_REDUCED_MS).toBeLessThan(START_SHOW_MS);
    });
});

describe('the tab memory', () => {
    it('remembers who it was shown to and forgets on logout', () => {
        const s = fakeStorage();
        expect(readStart(s)).toBeNull();
        rememberStart(s, 7);
        expect(s.data[START_STORAGE_KEY]).toBe('7');
        expect(readStart(s)).toBe('7');
        forgetStart(s);
        expect(readStart(s)).toBeNull();
    });

    it('survives a storage that refuses (private mode) and a missing storage', () => {
        const broken = {
            getItem: () => {
                throw new Error('denied');
            },
            setItem: () => {
                throw new Error('denied');
            },
            removeItem: () => {
                throw new Error('denied');
            },
        };
        expect(readStart(broken)).toBeNull();
        expect(() => rememberStart(broken, 7)).not.toThrow();
        expect(() => forgetStart(broken)).not.toThrow();
        expect(readStart(null)).toBeNull();
    });
});
