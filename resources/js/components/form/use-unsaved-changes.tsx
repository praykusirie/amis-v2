import { ConfirmDialog } from '@/components/confirm-dialog';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

type Leaving = { url: string; replace: boolean } | { back: true };

/**
 * Opt-in guard for a dirty form. Leaving by link (a GET visit) opens an AlertDialog; saving (non-GET) passes.
 * Render the returned `dialog` once in the page. A full page reload gets the browser's own prompt (beforeunload), as role-permissions does.
 */
export function useUnsavedChanges(dirty: boolean, busy = false) {
    const [leaving, setLeaving] = useState<Leaving | null>(null);
    const allowLeave = useRef(false);
    const active = dirty && !busy;

    useEffect(() => {
        if (!active) {
            return;
        }

        const beforeUnload = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', beforeUnload);
        const stop = router.on('before', (e) => {
            const { method, url, replace } = e.detail.visit;
            if (method !== 'get' || allowLeave.current) {
                return;
            }
            setLeaving({ url: url.href, replace });

            return false;
        });

        return () => {
            window.removeEventListener('beforeunload', beforeUnload);
            stop();
        };
    }, [active]);

    /** For a Cancel that goes back in history: browser Back does not fire Inertia's `before`, so route it through the guard. */
    function goBack() {
        if (active) {
            setLeaving({ back: true });
        } else {
            history.back();
        }
    }

    const dialog = (
        <ConfirmDialog
            open={!!leaving}
            onOpenChange={(open) => !open && setLeaving(null)}
            title="Leave without saving?"
            description="You have changes that are not saved. If you leave now they will be lost."
            confirmLabel="Discard changes"
            cancelLabel="Keep editing"
            destructive
            onConfirm={() => {
                if (!leaving) {
                    return;
                }
                if ('back' in leaving) {
                    history.back();

                    return;
                }
                allowLeave.current = true;
                router.visit(leaving.url, { replace: leaving.replace, onFinish: () => (allowLeave.current = false) });
            }}
        />
    );

    return { dialog, goBack };
}
