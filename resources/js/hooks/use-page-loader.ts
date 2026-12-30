import { createPageLoader, HIDDEN, type LoaderState, type VisitInfo } from '@/lib/page-loader';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** Follows Inertia's page changes and reports whether the slow-change loader should show, and what it should say. */
export function usePageLoader(): LoaderState {
    const [state, setState] = useState<LoaderState>(HIDDEN);

    useEffect(() => {
        const loader = createPageLoader(setState);

        const offStart = router.on('start', (event) => {
            const v = event.detail.visit;
            const info: VisitInfo = {
                method: v.method,
                toPath: v.url.pathname,
                fromPath: window.location.pathname,
                only: v.only ?? [],
                except: v.except ?? [],
                async: !!v.async,
                prefetch: !!v.prefetch,
                preserveState: v.preserveState as boolean | string,
                showProgress: v.showProgress !== false,
            };
            loader.start(info, v.url.href);
        });
        const offFinish = router.on('finish', (event) => {
            const v = event.detail.visit;
            loader.finish(v.url.href, { async: !!v.async, prefetch: !!v.prefetch, only: v.only ?? [], except: v.except ?? [] });
        });

        return () => {
            offStart();
            offFinish();
            loader.dispose();
        };
    }, []);

    return state;
}
