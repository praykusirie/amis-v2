import { nextInFlight, skeletonVisible, type VisitEvent } from '@/lib/own-visit';
import { router } from '@inertiajs/react';
import { useCallback, useReducer } from 'react';

type VisitOptions = Parameters<typeof router.get>[2];

/** `router.get` for this page's own filters, plus `loading` that is true only while one of THOSE visits runs. */
export function useOwnVisit() {
    const [inFlight, dispatch] = useReducer(nextInFlight, 0);

    const get = useCallback(
        (url: string, data: Parameters<typeof router.get>[1], options: VisitOptions = {}) =>
            router.get(url, data, {
                ...options,
                onStart: (visit) => {
                    dispatch('start' satisfies VisitEvent);
                    options.onStart?.(visit);
                },
                onFinish: (visit) => {
                    dispatch('finish' satisfies VisitEvent);
                    options.onFinish?.(visit);
                },
            }),
        [],
    );

    return { loading: skeletonVisible(inFlight), get };
}
