import { type BreadcrumbItem } from '@/types';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

interface Value {
    breadcrumbs: BreadcrumbItem[];
    /** True once a PageHeader shows the trail under the title, so the top bar hides its copy. */
    inline: boolean;
    setInline: (value: boolean) => void;
}

const BreadcrumbsContext = createContext<Value>({ breadcrumbs: [], inline: false, setInline: () => {} });

export function BreadcrumbsProvider({ breadcrumbs, children }: { breadcrumbs: BreadcrumbItem[]; children: ReactNode }) {
    const [inline, setInline] = useState(false);
    const value = useMemo(() => ({ breadcrumbs, inline, setInline }), [breadcrumbs, inline]);
    return <BreadcrumbsContext.Provider value={value}>{children}</BreadcrumbsContext.Provider>;
}

export const useBreadcrumbs = () => useContext(BreadcrumbsContext);

/** Called by PageHeader: claims the breadcrumb trail for the page body. */
export function useInlineBreadcrumbs() {
    const ctx = useBreadcrumbs();
    useEffect(() => {
        ctx.setInline(true);
        return () => ctx.setInline(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- setInline is stable
    }, []);
    return ctx.breadcrumbs;
}
