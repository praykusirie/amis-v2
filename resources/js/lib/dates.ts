/** Dates are shown in school time (Africa/Dar_es_Salaam), never the browser's zone. */
export function formatDate(value: string | null | undefined): string {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('en-GB', { timeZone: 'Africa/Dar_es_Salaam', day: 'numeric', month: 'short', year: 'numeric' });
}
