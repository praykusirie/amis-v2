import { cn } from '@/lib/utils';

interface Props {
    students: number;
    entered: number;
    total: number;
    /** "marks" or "ratings". */
    noun: string;
    saving: boolean;
    unsaved: boolean;
}

/**
 * One line above a data-entry grid: how it is saving, how many pupils, how much is filled in.
 * It replaces three tall number cards so more pupils fit on the screen. Real counts only.
 */
export function GridSummaryBar({ students, entered, total, noun, saving, unsaved }: Props) {
    const label = saving ? 'Saving…' : unsaved ? 'Not saved yet' : 'All saved';
    const left = total - entered;

    return (
        <div className="bg-card flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border px-4 py-2.5 text-sm" role="status" aria-live="polite">
            <span className="inline-flex items-center gap-2 font-medium">
                <span aria-hidden className={cn('size-2 rounded-full', unsaved || saving ? 'bg-warning' : 'bg-success')} />
                {label}
            </span>
            <span className="text-muted-foreground tabular-nums max-md:hidden">
                <strong className="text-foreground font-medium">{students}</strong> {students === 1 ? 'student' : 'students'}
            </span>
            <span className="text-muted-foreground tabular-nums">
                <strong className="text-foreground font-medium">
                    {entered} / {total}
                </strong>{' '}
                {noun}
                <span className="max-md:hidden"> entered{left > 0 ? `, ${left} still to enter` : ', all filled in'}</span>
            </span>
        </div>
    );
}
