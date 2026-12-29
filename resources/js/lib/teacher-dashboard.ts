import { type WorkCount } from '@/types/dashboard';

/** Whole percent done, or null when nothing is expected (so the page shows a dash, never 0%). */
export function percentDone(work: WorkCount | null | undefined): number | null {
    if (!work || work.expected <= 0) {
        return null;
    }
    return Math.round((Math.min(work.filled, work.expected) / work.expected) * 100);
}

export function greetingFor(hour: number): string {
    if (hour < 12) {
        return 'Good morning';
    }
    return hour < 17 ? 'Good afternoon' : 'Good evening';
}

/** "3 of 8 entered" style text for a work count. */
export function workText(work: WorkCount | null | undefined, noun: string): string {
    if (!work) {
        return '—';
    }
    return `${work.filled} of ${work.expected} ${noun}`;
}
