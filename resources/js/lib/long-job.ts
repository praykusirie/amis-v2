/** The words for jobs that run in the background (imports, PDF and spreadsheet exports). Real numbers only. */

/** Total of the counts a job has reported so far (ignores anything that is not a number). */
export function rowsSoFar(counts: Record<string, number> | null | undefined): number {
    return Object.values(counts ?? {}).reduce((sum, v) => (typeof v === 'number' && Number.isFinite(v) ? sum + v : sum), 0);
}

/** "N rows processed so far", or null while the job has not reported anything (the page then says it can take a minute). */
export function progressLine(counts: Record<string, number> | null | undefined): string | null {
    const rows = rowsSoFar(counts);

    return rows > 0 ? `${rows.toLocaleString('en-GB')} ${rows === 1 ? 'row' : 'rows'} processed so far.` : null;
}

export const TAKES_A_MINUTE = 'This can take a minute.';

/** Banner line on My exports while files are still being made (the notice above it already says it can take a minute). */
export function exportsBusyLine(preparing: number): string {
    return `Preparing ${preparing} ${preparing === 1 ? 'file' : 'files'}. You can leave this page; each file appears below when it is ready.`;
}
