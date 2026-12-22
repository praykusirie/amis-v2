import { type ServerRow } from '@/types/attendance';

/** One JSON post to the attendance routes, in the shape the page needs. Never throws. */
export type AttendanceOutcome =
    | { ok: true; rows: ServerRow[]; saved: number; cleared: number }
    | { ok: false; kind: 'conflict'; message: string; rows: ServerRow[] }
    | { ok: false; kind: 'offline' | 'signin' | 'forbidden' | 'locked' | 'refused'; message: string; field?: string };

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function postAttendance(path: 'register' | 'register/clear', body: Record<string, unknown>): Promise<AttendanceOutcome> {
    let response: Response;
    try {
        response = await fetch(`/attendance/${path}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
        });
    } catch {
        return { ok: false, kind: 'offline', message: 'No connection. Your choices are kept on this page. Press Save when you are back online.' };
    }

    const json = (await response.json().catch(() => ({}))) as {
        rows?: ServerRow[];
        saved?: number;
        cleared?: number;
        message?: string;
        errors?: Record<string, string[]>;
    };
    if (response.ok) {
        return { ok: true, rows: json.rows ?? [], saved: json.saved ?? 0, cleared: json.cleared ?? 0 };
    }
    const firstField = json.errors ? Object.keys(json.errors)[0] : undefined;
    const message = String(firstField ? json.errors![firstField][0] : (json.message ?? 'The register could not be saved.'));

    switch (response.status) {
        case 409:
            return { ok: false, kind: 'conflict', message, rows: json.rows ?? [] };
        case 423:
            return { ok: false, kind: 'locked', message };
        case 401:
        case 419:
            return {
                ok: false,
                kind: 'signin',
                message: 'Your session ended. Sign in again in another tab, then press Save. Your choices are kept here.',
            };
        case 403:
            return { ok: false, kind: 'forbidden', message: 'You may not record this class.' };
        default:
            return { ok: false, kind: 'refused', message, field: firstField };
    }
}
