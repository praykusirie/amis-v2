/**
 * The page-change loader: after a page change has been slow for a while, the content area shows the crest and a
 * sentence about what is opening. It never shows for quick changes, for filters on the same page, for partial
 * reloads, polling, background saves or form posts, and never on or towards the daily data-entry pages.
 */

/** Kill switch: set to false to turn the loader off everywhere without touching anything else. */
export const PAGE_LOADER_ENABLED = true;

/** The loader appears only when a page change takes longer than this. */
export const SHOW_AFTER_MS = 1500;
/** The sentence changes to "Still working…" after this. */
export const STILL_WORKING_MS = 8000;

/** Data-entry pages teachers use every day: the loader is never shown on them or on the way to them. */
const NEVER_PREFIXES = [
    '/assessment/marks',
    '/assessment/cpa',
    '/assessment/skills',
    '/assessment/absences',
    '/assessment/comments',
    '/assessment/corrections',
    '/assessment/releases',
    '/attendance/register',
];

export function isDailyEntryPath(pathname: string): boolean {
    return NEVER_PREFIXES.some((prefix) => pathname === prefix || pathname.startsWith(prefix + '/'));
}

export interface VisitInfo {
    method: string;
    /** Path of the page being opened. */
    toPath: string;
    /** Path of the page being left. */
    fromPath: string;
    only: string[];
    except: string[];
    async: boolean;
    prefetch: boolean;
    preserveState: boolean | string;
    showProgress: boolean;
}

export type BackgroundFlags = Pick<VisitInfo, 'async' | 'prefetch' | 'only' | 'except'>;

/**
 * Requests that run beside a page change and are not page changes themselves: hover prefetch, background requests and
 * partial reloads. They must never start, hide or end the loader (a prefetch of the page being opened has the same address).
 */
export function isBackgroundVisit(visit: BackgroundFlags): boolean {
    return visit.async || visit.prefetch || visit.only.length > 0 || visit.except.length > 0;
}

/** Only a plain GET from one page to another counts. */
export function shouldShowLoader(visit: VisitInfo, enabled: boolean = PAGE_LOADER_ENABLED): boolean {
    if (!enabled) return false;
    if (visit.method.toLowerCase() !== 'get') return false;
    if (visit.async || visit.prefetch || !visit.showProgress) return false;
    if (visit.only.length > 0 || visit.except.length > 0) return false;
    if (visit.preserveState) return false;
    if (visit.toPath === visit.fromPath) return false;
    if (isDailyEntryPath(visit.toPath) || isDailyEntryPath(visit.fromPath)) return false;
    return true;
}

const SENTENCES: Array<[string, string]> = [
    ['/dashboard', 'Opening your dashboard…'],
    ['/school-setup', 'Opening school setup…'],
    ['/classes', 'Opening classes…'],
    ['/students', 'Opening students…'],
    ['/staff', 'Opening staff…'],
    ['/subjects', 'Opening subjects…'],
    ['/class-staff', 'Opening class staff…'],
    ['/teacher-assignments', 'Opening teacher assignments…'],
    ['/student-subjects', 'Opening optional subjects…'],
    ['/sections', 'Opening sections…'],
    ['/year-groups', 'Opening year groups…'],
    ['/academic-years', 'Opening academic years…'],
    ['/planning', 'Opening planning…'],
    ['/homework', 'Opening homework…'],
    ['/reports', 'Opening reports…'],
    ['/attendance', 'Opening attendance…'],
    ['/assessment', 'Opening assessment…'],
    ['/settings', 'Opening settings…'],
    ['/roles', 'Opening roles…'],
    ['/imports', 'Opening imports…'],
];

export function sentenceFor(pathname: string, stillWorking: boolean): string {
    if (stillWorking) return 'Still working…';
    const hit = SENTENCES.find(([prefix]) => pathname === prefix || pathname.startsWith(prefix + '/'));
    return hit ? hit[1] : 'Opening the page…';
}

export interface LoaderState {
    visible: boolean;
    sentence: string;
}

export const HIDDEN: LoaderState = { visible: false, sentence: '' };

interface Timers {
    setTimeout: (fn: () => void, ms: number) => unknown;
    clearTimeout: (id: unknown) => void;
}

/** The little state machine behind the loader: one visit at a time, a new visit replaces the old one. */
export function createPageLoader(
    onChange: (state: LoaderState) => void,
    timers: Timers = { setTimeout: (f, m) => setTimeout(f, m), clearTimeout: (i) => clearTimeout(i as never) },
) {
    let showTimer: unknown = null;
    let stillTimer: unknown = null;
    let currentHref: string | null = null;

    const clear = () => {
        if (showTimer !== null) timers.clearTimeout(showTimer);
        if (stillTimer !== null) timers.clearTimeout(stillTimer);
        showTimer = null;
        stillTimer = null;
    };

    return {
        /** A page change started. Any earlier one is replaced; a change that must not show the loader just hides it. */
        start(visit: VisitInfo, href: string, enabled: boolean = PAGE_LOADER_ENABLED) {
            if (isBackgroundVisit(visit)) return;
            clear();
            currentHref = null;
            onChange(HIDDEN);
            if (!shouldShowLoader(visit, enabled)) return;

            currentHref = href;
            showTimer = timers.setTimeout(() => {
                onChange({ visible: true, sentence: sentenceFor(visit.toPath, false) });
                stillTimer = timers.setTimeout(
                    () => onChange({ visible: true, sentence: sentenceFor(visit.toPath, true) }),
                    STILL_WORKING_MS - SHOW_AFTER_MS,
                );
            }, SHOW_AFTER_MS);
        },
        /** A page change ended (arrived, failed or was cancelled). Only the visit being waited for can end the wait. */
        finish(href: string, visit: BackgroundFlags = { async: false, prefetch: false, only: [], except: [] }) {
            if (isBackgroundVisit(visit)) return;
            if (currentHref === null || href !== currentHref) return;
            clear();
            currentHref = null;
            onChange(HIDDEN);
        },
        dispose() {
            clear();
            currentHref = null;
        },
    };
}
