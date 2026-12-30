/** A date-only string (YYYY-MM-DD from the server, already in Africa/Dar_es_Salaam) shown as "Mon 5 Jan". Parsed as UTC so the browser's zone never moves the day. */
export function formatDay(value: string): string {
    return new Date(`${value}T00:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
}

export function formatSize(bytes: number): string {
    return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
