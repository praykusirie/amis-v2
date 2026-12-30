import { type LeadersPresent } from '@/types/dashboard';

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** Short weekday of a YYYY-MM-DD date, read as a calendar date (never shifted by the viewer's time zone). */
export function weekdayLabel(date: string): string {
    const [y, m, d] = date.split('-').map(Number);
    return DAYS[new Date(Date.UTC(y, m - 1, d)).getUTCDay()] ?? date;
}

/** The big number of the attendance card: a percent, or a dash when there is no register to count (never 0%). */
export function presentValue(present: LeadersPresent | null | undefined): string {
    return present?.pct == null ? '—' : `${present.pct}%`;
}

/** The note under it: a count when there is one, the server's own sentence when not. */
export function presentHint(present: LeadersPresent | null | undefined): string {
    if (!present) {
        return 'Attendance is not available to your role.';
    }
    if (present.state !== 'ready') {
        return present.message ?? 'There is no register today.';
    }
    return `${present.present} of ${present.students} present; ${present.not_recorded} not recorded yet.`;
}

/** Share of the largest group, 0 to 100, for the width of a bar. */
export function barPercent(value: number, max: number): number {
    return max <= 0 ? 0 : Math.round((value / max) * 100);
}
