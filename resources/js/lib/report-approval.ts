import { type StatusVariant } from '@/components/status-pill';
import { type ApprovalKind, type ApprovalResult, type PupilCardState, type RunPupil } from '@/types/report-cards';

/** One pill per pupil state: always icon plus text, never colour alone (StatusPill draws the icon). */
export const CARD_PILL: Record<PupilCardState, { label: string; variant: StatusVariant }> = {
    none: { label: 'No card', variant: 'inactive' },
    generating: { label: 'Generating', variant: 'pending' },
    ready: { label: 'Ready', variant: 'success' },
    draft: { label: 'Draft', variant: 'warning' },
    approved: { label: 'Approved', variant: 'pending' },
    published: { label: 'Published', variant: 'active' },
    reapproval: { label: 'Needs re-approval', variant: 'warning' },
    failed: { label: 'Failed', variant: 'error' },
};

export const REASON_MIN = 10;
export const REASON_MAX = 500;

/** Which pupil states each action can work on. */
const WORKS_ON: Record<ApprovalKind, PupilCardState[]> = {
    approve: ['ready', 'reapproval'],
    publish: ['approved'],
    unpublish: ['published'],
    withdraw: ['approved'],
};

const NOTHING: Record<ApprovalKind, string> = {
    approve: 'No card is ready to approve. Make the cards first.',
    publish: 'No approved card is waiting to be published.',
    unpublish: 'No published card to unpublish.',
    withdraw: 'No approved card to withdraw. A published card is unpublished first.',
};

export function countState(pupils: Pick<RunPupil, 'state'>[], states: PupilCardState[]): number {
    return pupils.filter((p) => states.includes(p.state)).length;
}

/** Why an approval button is off, in plain words, or null when it can be pressed. */
export function approvalWhy(kind: ApprovalKind, run: { term_open: boolean; pupils: Pick<RunPupil, 'state'>[] }): string | null {
    if (!run.term_open) return 'Cards are not open for this term, so nothing can be changed here.';

    return countState(run.pupils, WORKS_ON[kind]) === 0 ? NOTHING[kind] : null;
}

/** null when the reason is long enough; otherwise the sentence to show under the field. */
export function reasonProblem(text: string): string | null {
    const n = text.trim().length;
    if (n >= REASON_MIN) return null;

    return n === 0
        ? `Write a reason of at least ${REASON_MIN} characters.`
        : `Write ${REASON_MIN - n} more ${REASON_MIN - n === 1 ? 'character' : 'characters'} (at least ${REASON_MIN}).`;
}

const skippedTotal = (s: ApprovalResult['skipped']): number => (typeof s === 'number' ? s : Object.values(s ?? {}).reduce((a, b) => a + b, 0));

/** The result of the last request, e.g. "Approved 12, 18 remaining, press Approve again." Null when nothing was flashed. */
export function approvalMessage(r: ApprovalResult | null | undefined): string | null {
    if (!r) return null;
    const skipped = skippedTotal(r.skipped);
    const tail = skipped > 0 ? `, ${skipped} skipped` : '';
    if (r.approved !== undefined) {
        return (r.remaining ?? 0) > 0
            ? `Approved ${r.approved}, ${r.remaining} remaining, press Approve again.${tail ? ` (${skipped} skipped so far.)` : ''}`
            : `Approved ${r.approved}${tail}.`;
    }
    if (r.published !== undefined) return `Published ${r.published}${tail}.`;
    if (r.changed !== undefined) return `Changed ${r.changed}${tail}.`;

    return null;
}

export const hasRemaining = (r: ApprovalResult | null | undefined): boolean => (r?.remaining ?? 0) > 0;
