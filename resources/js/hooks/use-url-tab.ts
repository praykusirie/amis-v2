import { router, usePage } from '@inertiajs/react';

/**
 * Tab state in the URL (`?tab=guardians`) so refresh and Back work. Switching is a client-side
 * history change keeping whatever props the page holds now (never a stale copy): no request, and flashed props survive.
 * `setTab(next, true)` replaces the entry instead: used after a write, whose redirect drops `?tab`.
 */
export function useUrlTab<T extends string>(allowed: readonly T[], fallback: T, param = 'tab') {
    const page = usePage();
    const tabOf = (search: string) => allowed.find((t) => t === new URLSearchParams(search).get(param)) ?? fallback;
    const tab = tabOf(new URL(page.url, window.location.origin).search);

    function setTab(next: T, replace = false) {
        // Read the live URL: this is also called from onSuccess callbacks created before the redirect.
        const target = new URL(window.location.href);
        if (next === tabOf(target.search)) return;
        if (next === fallback) target.searchParams.delete(param);
        else target.searchParams.set(param, next);
        const visit = {
            url: target.pathname + target.search,
            component: page.component,
            preserveState: true,
            preserveScroll: true,
        };
        if (replace) router.replace(visit);
        else router.push(visit);
    }

    return [tab, setTab] as const;
}
