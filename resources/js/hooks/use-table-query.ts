import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';

type Params = Record<string, string | number | undefined | null>;

/**
 * URL-synced list state. Every change is a GET visit that keeps the current rows on screen
 * (preserveState) while `busy` is true, and resets to page 1 unless a page is given.
 */
export function useTableQuery(path: string, current: Params) {
    const [busy, setBusy] = useState(false);

    const visit = useCallback(
        (next: Params) => {
            const merged: Params = { ...current, page: undefined, ...next };
            const clean = Object.fromEntries(Object.entries(merged).filter(([, v]) => v !== undefined && v !== null && v !== ''));
            router.get(path, clean as never, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            });
        },
        [path, current],
    );

    return { busy, visit };
}
