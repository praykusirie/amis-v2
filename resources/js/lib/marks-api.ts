import { type FailureKind, type ServerCell } from '@/lib/marks-grid';

export interface MarksResponse {
    cells: ServerCell[];
    rows: { student_id: number; final: number | null; grade: string | null; parts: Record<string, number> }[];
}

export type MarksOutcome =
    | { ok: true; data: MarksResponse }
    | { ok: false; kind: FailureKind; message: string }
    | { ok: false; kind: 'conflict'; message: string; cells: ServerCell[] };

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** One JSON post to the marks routes. Never throws: the grid decides what each failure means for the typed marks. */
export async function postMarks(path: 'marks' | 'marks/clear' | 'marks/absence', body: Record<string, unknown>): Promise<MarksOutcome> {
    let response: Response;
    try {
        response = await fetch(`/assessment/${path}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
        });
    } catch {
        return { ok: false, kind: 'offline', message: 'No connection. Your marks are kept on this page. Press Try again when you are back online.' };
    }

    const json = (await response.json().catch(() => ({}))) as Record<string, unknown> & { errors?: Record<string, string[]> };
    if (response.ok) {
        return { ok: true, data: json as unknown as MarksResponse };
    }
    const text = (fallback: string) => String(json.errors ? Object.values(json.errors)[0]?.[0] : (json.message ?? fallback));

    switch (response.status) {
        case 423:
            return { ok: false, kind: 'locked', message: text('Entry is closed for this term.') };
        case 409:
            return { ok: false, kind: 'conflict', message: text('Someone else changed these marks.'), cells: (json.cells ?? []) as ServerCell[] };
        case 401:
        case 419:
            return {
                ok: false,
                kind: 'signin',
                message: 'Your session ended. Sign in again in another tab, then press Try again. Your marks are kept here.',
            };
        case 403:
            return { ok: false, kind: 'forbidden', message: 'You may not enter marks for this class and subject.' };
        default:
            return { ok: false, kind: 'refused', message: text('The marks could not be saved.') };
    }
}
