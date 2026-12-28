import { type RunBatch } from '@/types/report-cards';

/** Share of a run that has been handled (made or failed), as a whole percent. A run with no pupils reads 0. */
export function runPercent(batch: Pick<RunBatch, 'total' | 'done' | 'failed'>): number {
    return batch.total > 0 ? Math.min(100, Math.round(((batch.done + batch.failed) / batch.total) * 100)) : 0;
}

/** Same rule as the server: retry needs a finished (or stuck) run with failed or waiting pupils, or a stopped run that has no zip. */
export function canRetryRun(
    batch: Pick<RunBatch, 'active' | 'stale' | 'failed' | 'pending' | 'status' | 'zip_ready'> | null,
    mayGenerate: boolean,
): boolean {
    if (!mayGenerate || batch === null || (batch.active && !batch.stale)) return false;
    // A stopped run whose cards are all made (the zip step failed) only needs the last step again.
    return batch.failed + batch.pending > 0 || (batch.status === 'failed' && !batch.zip_ready);
}
