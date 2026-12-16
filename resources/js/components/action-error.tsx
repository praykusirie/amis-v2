import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { usePage } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';

/** A refused action (a delete blocked by a rule, say) stays on screen as an inline alert: a toast would vanish before it is read. */
export function ActionError({ errorKey, title }: { errorKey: string; title: string }) {
    const message = (usePage().props.errors as Record<string, string> | undefined)?.[errorKey];
    if (!message) return null;

    return (
        <Alert variant="destructive" className="mb-4">
            <CircleAlert aria-hidden />
            <AlertTitle>{title}</AlertTitle>
            <AlertDescription>{message}</AlertDescription>
        </Alert>
    );
}
