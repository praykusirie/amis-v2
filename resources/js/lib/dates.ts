/** Dates are shown in school time (Africa/Dar_es_Salaam), never the browser's zone. */
export function formatDate(value: string | null | undefined): string {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', day: 'numeric', month: 'short', year: 'numeric' });
}

/** Date and time to the second, in school time. Used where the exact end matters. */
export function formatDateTime(value: string | null | undefined): string {
    if (!value) return '—';
    return new Date(value).toLocaleString('en-GB', {
        timeZone: 'Africa/Dar_es_Salaam',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    });
}

/** Time of day in school time, 24 hour. */
export function formatTime(value: string | null | undefined): string {
    if (!value) return '—';
    return new Date(value).toLocaleTimeString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
}
