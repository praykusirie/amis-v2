import { type TotalsSource } from '@/types/attendance';

/** A zero prints as 0 and a blank (never counted) prints as nothing, so a card never claims 0 days for a pupil nobody has counted. */
export function formatDays(value: number | null): string {
    return value === null ? '' : String(value);
}

export const SOURCE_LABELS: Record<TotalsSource, string> = { auto: 'From registers', manual: 'Typed in', legacy: 'Imported' };

/** Only the numbers the person changed are sent, so a field they did not touch is not turned into a typed one. A blank box is "no change". */
export function changedFields(
    row: { days_of_school: number | null; days_absent: number | null },
    typed: { days_of_school: string; days_absent: string },
): { days_of_school?: number; days_absent?: number } {
    const out: { days_of_school?: number; days_absent?: number } = {};
    for (const key of ['days_of_school', 'days_absent'] as const) {
        const text = typed[key].trim();
        if (text !== '' && Number(text) !== row[key]) {
            out[key] = Number(text);
        }
    }

    return out;
}
