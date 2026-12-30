import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    createPageLoader,
    HIDDEN,
    isBackgroundVisit,
    isDailyEntryPath,
    sentenceFor,
    shouldShowLoader,
    SHOW_AFTER_MS,
    STILL_WORKING_MS,
    type LoaderState,
    type VisitInfo,
} from './page-loader';

const visit = (over: Partial<VisitInfo> = {}): VisitInfo => ({
    method: 'get',
    toPath: '/classes',
    fromPath: '/students',
    only: [],
    except: [],
    async: false,
    prefetch: false,
    preserveState: false,
    showProgress: true,
    ...over,
});

describe('shouldShowLoader', () => {
    it('accepts a plain GET from one page to another', () => {
        expect(shouldShowLoader(visit())).toBe(true);
    });

    it('never shows for form posts, partial reloads, polling, prefetch or hidden progress', () => {
        expect(shouldShowLoader(visit({ method: 'post' }))).toBe(false);
        expect(shouldShowLoader(visit({ method: 'put' }))).toBe(false);
        expect(shouldShowLoader(visit({ only: ['run'] }))).toBe(false);
        expect(shouldShowLoader(visit({ except: ['classes'] }))).toBe(false);
        expect(shouldShowLoader(visit({ async: true }))).toBe(false);
        expect(shouldShowLoader(visit({ prefetch: true }))).toBe(false);
        expect(shouldShowLoader(visit({ showProgress: false }))).toBe(false);
    });

    it('never shows for filters or paging on the same page', () => {
        expect(shouldShowLoader(visit({ preserveState: true }))).toBe(false);
        expect(shouldShowLoader(visit({ toPath: '/students', fromPath: '/students' }))).toBe(false);
    });

    it('never shows on or towards the daily data-entry pages', () => {
        for (const path of [
            '/assessment/marks',
            '/assessment/cpa',
            '/assessment/skills',
            '/assessment/absences',
            '/assessment/comments/class',
            '/assessment/corrections',
            '/assessment/releases',
            '/attendance/register',
        ]) {
            expect(shouldShowLoader(visit({ toPath: path }))).toBe(false);
            expect(shouldShowLoader(visit({ fromPath: path }))).toBe(false);
        }
    });

    it('can be switched off', () => {
        expect(shouldShowLoader(visit(), false)).toBe(false);
    });
});

describe('isBackgroundVisit', () => {
    it('is true for prefetch, background and partial requests only', () => {
        const base = { async: false, prefetch: false, only: [], except: [] };
        expect(isBackgroundVisit(base)).toBe(false);
        expect(isBackgroundVisit({ ...base, async: true })).toBe(true);
        expect(isBackgroundVisit({ ...base, prefetch: true })).toBe(true);
        expect(isBackgroundVisit({ ...base, only: ['a'] })).toBe(true);
        expect(isBackgroundVisit({ ...base, except: ['a'] })).toBe(true);
    });
});

describe('isDailyEntryPath', () => {
    it('matches the grids and their sub-paths only', () => {
        expect(isDailyEntryPath('/assessment/marks')).toBe(true);
        expect(isDailyEntryPath('/assessment/marks/export')).toBe(true);
        expect(isDailyEntryPath('/assessment/marksheet')).toBe(false);
        expect(isDailyEntryPath('/attendance/dashboard')).toBe(false);
        expect(isDailyEntryPath('/assessment/schemes')).toBe(false);
    });
});

describe('sentenceFor', () => {
    it('names what is opening, with a plain fallback and a still-working sentence', () => {
        expect(sentenceFor('/classes/4', false)).toBe('Opening classes…');
        expect(sentenceFor('/something-new', false)).toBe('Opening the page…');
        expect(sentenceFor('/classes', true)).toBe('Still working…');
    });
});

describe('createPageLoader', () => {
    let states: LoaderState[];
    let loader: ReturnType<typeof createPageLoader>;

    beforeEach(() => {
        vi.useFakeTimers();
        states = [];
        loader = createPageLoader((s) => states.push(s));
    });
    afterEach(() => {
        loader.dispose();
        vi.useRealTimers();
    });
    const last = () => states[states.length - 1];

    it('shows nothing for a quick change', () => {
        loader.start(visit(), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS - 1);
        expect(states.some((s) => s.visible)).toBe(false);
        loader.finish('http://x/classes');
        vi.advanceTimersByTime(20000);
        expect(states.some((s) => s.visible)).toBe(false);
    });

    it('shows the sentence after 1.5 seconds and "Still working…" after 8 seconds', () => {
        loader.start(visit(), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        expect(last()).toEqual({ visible: true, sentence: 'Opening classes…' });
        vi.advanceTimersByTime(STILL_WORKING_MS - SHOW_AFTER_MS - 1);
        expect(last()).toEqual({ visible: true, sentence: 'Opening classes…' });
        vi.advanceTimersByTime(1);
        expect(last()).toEqual({ visible: true, sentence: 'Still working…' });
    });

    it('hides when the page arrives and stays hidden', () => {
        loader.start(visit(), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        loader.finish('http://x/classes');
        expect(last()).toEqual(HIDDEN);
        vi.advanceTimersByTime(20000);
        expect(last()).toEqual(HIDDEN);
    });

    it('a newer change replaces the older one, and the older one finishing does not hide the newer', () => {
        loader.start(visit(), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        loader.start(visit({ toPath: '/staff' }), 'http://x/staff');
        expect(last()).toEqual(HIDDEN);
        loader.finish('http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        expect(last()).toEqual({ visible: true, sentence: 'Opening staff…' });
    });

    it('a change that must not show the loader hides a loader left by an earlier one', () => {
        loader.start(visit(), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        loader.start(visit({ toPath: '/assessment/marks' }), 'http://x/assessment/marks');
        expect(last()).toEqual(HIDDEN);
        vi.advanceTimersByTime(20000);
        expect(states.filter((s) => s.visible)).toHaveLength(1);
    });

    it('a prefetch of the same page, started and finished meanwhile, neither hides nor ends the loader', () => {
        loader.start(visit(), 'http://x/classes');
        loader.start(visit({ prefetch: true, async: true, showProgress: false }), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        expect(last()).toEqual({ visible: true, sentence: 'Opening classes…' });
        loader.finish('http://x/classes', { prefetch: true, async: true, only: [], except: [] });
        expect(last()).toEqual({ visible: true, sentence: 'Opening classes…' });
        loader.finish('http://x/classes');
        expect(last()).toEqual(HIDDEN);
    });

    it('a partial reload during a page change does not disturb it', () => {
        loader.start(visit(), 'http://x/classes');
        loader.start(visit({ only: ['run'] }), 'http://x/classes');
        vi.advanceTimersByTime(SHOW_AFTER_MS);
        expect(last().visible).toBe(true);
    });

    it('does nothing when switched off', () => {
        loader.start(visit(), 'http://x/classes', false);
        vi.advanceTimersByTime(20000);
        expect(states.some((s) => s.visible)).toBe(false);
    });
});
