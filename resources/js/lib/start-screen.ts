import { isDailyEntryPath } from '@/lib/page-loader';

/**
 * The start screen: the crest lights its torch once after someone signs in, then fades away (about 2 seconds,
 * or at once on a click or key press). It never shows on later page changes, never on the daily data-entry pages,
 * and never on the login or parent pages (it lives only in the staff layout).
 */

/** Kill switch: set to false to turn the start screen off everywhere without touching anything else. */
export const START_SCREEN_ENABLED = true;

export const START_STORAGE_KEY = 'myamis-start-shown';

/** How long the screen stays, then how long the fade out takes. Reduced motion gets a shorter, still screen. */
export const START_SHOW_MS = 1800;
export const START_SHOW_REDUCED_MS = 1000;
export const START_FADE_MS = 300;

interface StartInput {
    enabled?: boolean;
    userId: number | string | null | undefined;
    /** What this browser tab remembers from the last time (the id of the person it was shown to). */
    stored: string | null;
    pathname: string;
}

/** Show once per sign-in: the tab remembers who it was shown to, and logging out forgets it. */
export function shouldShowStart({ enabled = START_SCREEN_ENABLED, userId, stored, pathname }: StartInput): boolean {
    if (!enabled || userId === null || userId === undefined) {
        return false;
    }
    if (isDailyEntryPath(pathname)) {
        return false;
    }

    return stored !== String(userId);
}

export function startDuration(reducedMotion: boolean): number {
    return reducedMotion ? START_SHOW_REDUCED_MS : START_SHOW_MS;
}

/** The tab's memory: kept in sessionStorage, which a closed tab or browser forgets by itself. */
export function readStart(storage: Pick<Storage, 'getItem'> | null): string | null {
    try {
        return storage?.getItem(START_STORAGE_KEY) ?? null;
    } catch {
        return null;
    }
}

export function rememberStart(storage: Pick<Storage, 'setItem'> | null, userId: number | string): void {
    try {
        storage?.setItem(START_STORAGE_KEY, String(userId));
    } catch {
        // Private mode or a full store: the screen may show again, which is harmless.
    }
}

export function forgetStart(storage: Pick<Storage, 'removeItem'> | null): void {
    try {
        storage?.removeItem(START_STORAGE_KEY);
    } catch {
        // Nothing to forget.
    }
}
