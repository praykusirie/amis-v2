import { type DashboardView } from '@/types/attendance';

/** Add whole days to a Y-m-d date without touching the browser's time zone. */
function addDays(date: string, days: number): string {
    const d = new Date(`${date}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);

    return d.toISOString().slice(0, 10);
}

/** The date one step back or forward in the chosen view: a day, a week or a month. */
export function shiftDate(view: DashboardView, date: string, direction: -1 | 1): string {
    if (view === 'day') {
        // Skip weekends so Previous and Next land on a day that can have a register.
        let next = addDays(date, direction);
        while ([0, 6].includes(new Date(`${next}T00:00:00Z`).getUTCDay())) {
            next = addDays(next, direction);
        }

        return next;
    }
    if (view === 'week') {
        return addDays(date, 7 * direction);
    }
    const [y, m] = date.split('-').map(Number);
    const d = new Date(Date.UTC(y, m - 1 + direction, 1));

    return d.toISOString().slice(0, 10);
}

/** The first day of the period a date falls in. */
function startOf(view: DashboardView, date: string): string {
    if (view === 'week') {
        return addDays(date, -((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7));
    }

    return view === 'month' ? `${date.slice(0, 7)}-01` : date;
}

/** Next is not offered when the next period starts after today; the server brings a later date back to today anyway. */
export function canGoForward(view: DashboardView, date: string, today: string): boolean {
    return startOf(view, shiftDate(view, date, 1)) <= today;
}

export function formatPct(pct: number | null): string {
    return pct === null ? '—' : `${pct}%`;
}

/** The URL for a view and date: the state that survives refresh and back/forward. */
export function dashboardUrl(view: DashboardView, date: string): string {
    return `/attendance/dashboard?view=${view}&date=${date}`;
}
