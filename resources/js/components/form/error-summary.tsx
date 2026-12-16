import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { OctagonX } from 'lucide-react';

interface Props {
    errors: Record<string, string | undefined>;
    /** Field id (= error key) to the label the user sees. */
    labels: Record<string, string>;
}

/** Only for forms with more than 5 fields. Each line jumps to its field. */
export function ErrorSummary({ errors, labels }: Props) {
    const keys = Object.keys(errors).filter((k) => errors[k]);
    if (keys.length === 0) {
        return null;
    }

    return (
        <Alert variant="destructive" role="alert" className="mb-4">
            <OctagonX className="size-4" aria-hidden />
            <AlertTitle>{keys.length === 1 ? 'Fix 1 problem to continue' : `Fix ${keys.length} problems to continue`}</AlertTitle>
            <AlertDescription>
                <ul className="list-disc space-y-1 pl-4">
                    {keys.map((k) => (
                        <li key={k}>
                            {labels[k] ? (
                                <a
                                    href={`#${k}`}
                                    className="underline"
                                    onClick={(e) => {
                                        e.preventDefault();
                                        document.getElementById(k)?.focus();
                                    }}
                                >
                                    {labels[k]}
                                </a>
                            ) : null}
                            {labels[k] ? ': ' : ''}
                            {errors[k]}
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
