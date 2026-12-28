import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Save, X } from 'lucide-react';
import { createContext, useContext } from 'react';

/** FormPage supplies a guarded "go back"; outside a FormPage Cancel just goes back. */
export const GoBackContext = createContext<() => void>(() => history.back());

interface Props {
    processing: boolean;
    /** "Add class" */
    submitLabel: string;
    /** "Adding…" */
    processingLabel: string;
    /** Where Cancel goes. Leave out when the form can be opened from several pages: Cancel then goes back. */
    cancelHref?: string;
    /** Long forms keep Save in reach at the bottom of the scroll area. */
    sticky?: boolean;
    /** Why Save is off, when it is. Never leave a button silently disabled. */
    disabledReason?: string;
}

export function FormActions({ processing, submitLabel, processingLabel, cancelHref, sticky, disabledReason }: Props) {
    const goBack = useContext(GoBackContext);

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-2 pt-2',
                sticky && 'bg-background sticky bottom-0 z-10 -mx-4 border-t px-4 py-3 sm:-mx-6 sm:px-6',
            )}
        >
            <Button type="submit" disabled={processing || !!disabledReason} className="max-md:h-11">
                {processing ? (
                    <InlineSpinner label={processingLabel} />
                ) : (
                    <>
                        <Save aria-hidden /> {submitLabel}
                    </>
                )}
            </Button>
            {cancelHref ? (
                <Button variant="outline" asChild className="max-md:h-11">
                    <Link href={cancelHref}>
                        <X aria-hidden /> Cancel
                    </Link>
                </Button>
            ) : (
                <Button type="button" variant="outline" className="max-md:h-11" onClick={goBack}>
                    <X aria-hidden /> Cancel
                </Button>
            )}
            {disabledReason && <p className="text-muted-foreground w-full text-sm">{disabledReason}</p>}
        </div>
    );
}
