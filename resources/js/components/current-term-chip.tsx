import { termChipText, type CurrentTerm } from '@/lib/current-terms';
import { usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';

/** Year and term as read-only text. They are set by the school, never picked here. */
export function CurrentTermChip() {
    const { schoolTerms } = usePage<{ schoolTerms?: CurrentTerm[] }>().props;
    const text = termChipText(Array.isArray(schoolTerms) ? schoolTerms : []);

    if (text === null) {
        return null;
    }

    return (
        <span
            className="bg-muted text-muted-foreground ml-auto inline-flex min-w-0 items-center gap-2 rounded-full border px-3 py-1 text-xs sm:text-sm"
            title="The year and term are set by the school and change automatically."
        >
            <CalendarDays className="size-4 shrink-0" aria-hidden />
            <span className="truncate">{text}</span>
        </span>
    );
}
