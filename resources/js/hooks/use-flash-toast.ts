import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

type Flash = { message?: string | null; status?: string | null; error?: string | null } | undefined;

// Shown once per page load. A back/forward navigation restores old props without a 'success' event, so it never re-toasts.
let initialShown = false;

function show(flash: Flash) {
    // The id makes sonner replace an identical toast instead of stacking a duplicate.
    for (const text of [flash?.message, flash?.status]) {
        // Framework status codes such as 'verification-link-sent' have no spaces and are not user text.
        if (text && text.includes(' ')) toast.success(text, { id: `flash-ok-${text}` });
    }
    if (flash?.error) toast.error(flash.error, { id: `flash-err-${flash.error}`, duration: 8000 });
}

/** Turns flashed `message`, `status` and `error` into toasts. Mount once in the app layout. */
export function useFlashToast() {
    const flash = (usePage().props as { flash?: Flash }).flash;

    useEffect(() => {
        if (!initialShown) {
            initialShown = true;
            show(flash);
        }
        return router.on('success', (e) => show((e.detail.page.props as { flash?: Flash }).flash));
        // eslint-disable-next-line react-hooks/exhaustive-deps -- subscribe once per layout mount
    }, []);

    return flash?.error ?? null;
}
