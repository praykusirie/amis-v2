import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { OctagonX } from 'lucide-react';

interface Props {
    title?: string;
    /** Plain language: the problem and the fix. Never an exception message. */
    message?: string;
    onRetry?: () => void;
}

export function ErrorState({ title = 'We could not load this', message = 'Check your connection and try again.', onRetry }: Props) {
    return (
        <Alert variant="destructive" role="alert">
            <OctagonX className="size-4" aria-hidden />
            <AlertTitle>{title}</AlertTitle>
            <AlertDescription>
                <p>{message}</p>
                {onRetry && (
                    <Button variant="outline" size="sm" className="mt-3" onClick={onRetry}>
                        Try again
                    </Button>
                )}
            </AlertDescription>
        </Alert>
    );
}
