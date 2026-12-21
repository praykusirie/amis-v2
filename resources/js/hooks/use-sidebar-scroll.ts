import { useEffect, useRef } from 'react';

/** Survives page changes: every page remounts the sidebar, which would otherwise reset the scroll box to the top. */
let savedTop: number | null = null;

/** Keep the sidebar's scroll position between pages; on the very first load, bring the active item into view. */
export function useSidebarScroll() {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const el = ref.current;
        if (!el) return;

        if (savedTop === null) el.querySelector<HTMLElement>('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
        else el.scrollTop = savedTop;
        savedTop = el.scrollTop;

        const onScroll = () => {
            savedTop = el.scrollTop;
        };
        el.addEventListener('scroll', onScroll, { passive: true });
        return () => el.removeEventListener('scroll', onScroll);
    }, []);

    return ref;
}
