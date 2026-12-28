import { type RunBatch } from '@/types/report-cards';

/** Share of a run that has been handled (made or failed), as a whole percent. A run with no pupils reads 0. */
export function runPercent(batch: Pick<RunBatch, 'total' | 'done' | 'failed'>): number {
    return batch.total > 0 ? Math.min(100, Math.round(((batch.done + batch.failed) / batch.total) * 100)) : 0;
}

/** Same rule as the server: retry needs a finished (or stuck) run that still has failed or waiting pupils. */
export function canRetryRun(batch: Pick<RunBatch, 'active' | 'stale' | 'failed' | 'pending'> | null, mayGenerate: boolean): boolean {
    return mayGenerate && batch !== null && (!batch.active || batch.stale) && batch.failed + batch.pending > 0;
}
