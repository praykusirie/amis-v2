import { fitsWidth } from '@/lib/table-fit';
import { useEffect, useState } from 'react';

/** Whether the table inside `el` fits its width. Sticky headers only work when the wrapper does not scroll, so callers scroll sideways only when this is false. */
export function useTableFits() {
    const [el, setEl] = useState<HTMLElement | null>(null);
    const [fits, setFits] = useState(true);

    useEffect(() => {
        if (!el) return;
        const measure = () => setFits(fitsWidth(el.scrollWidth, el.clientWidth));
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(el);
        if (el.firstElementChild) observer.observe(el.firstElementChild);
        return () => observer.disconnect();
    }, [el]);

    return [setEl, fits] as const;
}
