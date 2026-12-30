import { LongJobNotice } from '@/components/long-job-notice';
import { Card, CardContent } from '@/components/ui/card';
import { progressLine } from '@/lib/long-job';

interface Props {
    title: string;
    /** Counts reported so far by the job. */
    counts: Record<string, number> | null;
    lastUpdated: Date | null;
    nextStep: string;
}

/** Shown while a queued job runs. Real counts, what happens next, and that leaving is fine. */
export function ImportStatusPanel({ title, counts, lastUpdated, nextStep }: Props) {
    return (
        <Card>
            <CardContent className="p-4">
                <LongJobNotice title={title} progress={progressLine(counts)}>
                    <p className="text-muted-foreground text-sm">{nextStep}</p>
                    <p className="text-muted-foreground text-sm">
                        You can leave this page and come back. This import stays in your list and keeps running.
                    </p>
                    {lastUpdated && (
                        <p className="text-muted-foreground text-xs">
                            Last updated {lastUpdated.toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam' })}
                        </p>
                    )}
                </LongJobNotice>
            </CardContent>
        </Card>
    );
}
