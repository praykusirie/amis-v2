import { InlineSpinner } from '@/components/inline-spinner';
import { Card, CardContent } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';

interface Props {
    title: string;
    /** Counts reported so far by the job. */
    counts: Record<string, number> | null;
    lastUpdated: Date | null;
    nextStep: string;
}

/** Shown while a queued job runs. Real counts, what happens next, and that leaving is fine. */
export function ImportStatusPanel({ title, counts, lastUpdated, nextStep }: Props) {
    const entries = Object.entries(counts ?? {}).filter(([, v]) => typeof v === 'number');
    const rows = entries.reduce((sum, [, v]) => sum + v, 0);

    return (
        <Card>
            <CardContent className="space-y-3 p-4" role="status" aria-live="polite">
                <InlineSpinner label={title} />
                {rows > 0 ? <p className="text-sm">{rows} rows processed so far.</p> : <Progress className="max-w-sm" aria-label={title} />}
                <p className="text-muted-foreground text-sm">{nextStep}</p>
                <p className="text-muted-foreground text-sm">
                    You can leave this page and come back. This import stays in your list and keeps running.
                </p>
                {lastUpdated && (
                    <p className="text-muted-foreground text-xs">
                        Last updated {lastUpdated.toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam' })}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
