import { CrestMark } from '@/components/crest-mark';
import { Progress } from '@/components/ui/progress';
import { TAKES_A_MINUTE } from '@/lib/long-job';

interface Props {
    /** What is happening, in plain words ("Checking your file"). */
    title: string;
    /** A real figure when the job has reported one ("120 rows processed so far."). */
    progress?: string | null;
    /** Extra sentences under the title. */
    children?: React.ReactNode;
}

/**
 * For jobs that run in the background: the crest breathes slowly beside what is happening. With no real figure yet the bar
 * stays unfilled and the page says it can take a minute. Reduced motion: the crest stands still. The words are the announcement.
 */
export function LongJobNotice({ title, progress, children }: Props) {
    return (
        <div role="status" aria-live="polite" className="flex items-start gap-4">
            <span className="crest-breathe shrink-0">
                <CrestMark size={56} animated />
            </span>
            <div className="space-y-2">
                <p className="font-medium">{title}</p>
                {progress ? <p className="text-sm">{progress}</p> : <Progress className="max-w-sm" aria-label={title} />}
                {!progress && <p className="text-muted-foreground text-sm">{TAKES_A_MINUTE}</p>}
                {children}
            </div>
        </div>
    );
}
