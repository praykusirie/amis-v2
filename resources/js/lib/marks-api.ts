import { type FailureKind, type ServerCell } from '@/lib/marks-grid';
import { type ServerRating } from '@/lib/ratings-grid';

export interface MarksResponse {
    cells: ServerCell[];
    rows: { student_id: number; final: number | null; grade: string | null; parts: Record<string, number> }[];
}

/** What one JSON post came to: saved, refused with a kind the grid knows, or a conflict with the current cells. */
export type Outcome<Data, Cell> =
    { ok: true; data: Data } | { ok: false; kind: FailureKind; message: string } | { ok: false; kind: 'conflict'; message: string; cells: Cell[] };

export type MarksOutcome = Outcome<MarksResponse, ServerCell>;

function xsrf(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** One JSON post to the marks routes. Never throws: the grid decides what each failure means for the typed marks. */
export function postMarks(path: 'marks' | 'marks/clear' | 'marks/absence', body: Record<string, unknown>): Promise<MarksOutcome> {
    return postJson<MarksResponse, ServerCell>(path, body, 'You may not enter marks for this class and subject.', 'The marks could not be saved.');
}

async function postJson<Data, Cell>(path: string, body: Record<string, unknown>, forbidden: string, refused: string): Promise<Outcome<Data, Cell>> {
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
        return { ok: true, data: json as unknown as Data };
    }
    const text = (fallback: string) => String(json.errors ? Object.values(json.errors)[0]?.[0] : (json.message ?? fallback));

    switch (response.status) {
        case 423:
            return { ok: false, kind: 'locked', message: text('Entry is closed for this term.') };
        case 409:
            return { ok: false, kind: 'conflict', message: text('Someone else changed these marks.'), cells: (json.cells ?? []) as Cell[] };
        case 401:
        case 419:
            return {
                ok: false,
                kind: 'signin',
                message: 'Your session ended. Sign in again in another tab, then press Try again. Your marks are kept here.',
            };
        case 403:
            return { ok: false, kind: 'forbidden', message: forbidden };
        default:
            return { ok: false, kind: 'refused', message: text(refused) };
    }
}

export interface RatingsResponse {
    cells: ServerRating[];
}

/** One JSON post to the CPA or skill routes; the same failure kinds as marks, so the page treats them alike. */
export function postRatings(
    path: 'cpa' | 'cpa/clear' | 'skills' | 'skills/clear',
    body: Record<string, unknown>,
): Promise<Outcome<RatingsResponse, ServerRating>> {
    return postJson<RatingsResponse, ServerRating>(path, body, 'You may not rate this class and subject.', 'The ratings could not be saved.');
}

/** One JSON post to the comment routes (save or suggest); the same failure kinds as marks. */
export function postComments<Data>(
    path: 'comments/class' | 'comments/subject' | 'comments/class/suggest' | 'comments/subject/suggest',
    body: Record<string, unknown>,
): Promise<Outcome<Data, never>> {
    return postJson<Data, never>(path, body, 'You may not write comments for this class.', 'The comments could not be saved.');
}
