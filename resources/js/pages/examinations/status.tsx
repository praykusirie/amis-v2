import { StatusPill } from '@/components/status-pill';

export type PaperStatus = 'submitted' | 'approved' | 'rejected' | 'printed';

export interface PaperRow {
    uuid: string;
    title: string;
    type: 'exam' | 'worksheet';
    status: PaperStatus;
    class: string;
    subject: string;
    copies: number;
    copies_printed?: number | null;
    needed_by: string;
    past_needed_by: boolean;
}

export const STATUS_LABEL: Record<PaperStatus, string> = {
    submitted: 'Waiting for review',
    approved: 'Waiting to print',
    rejected: 'Rejected',
    printed: 'Printed',
};

const VARIANT = { submitted: 'pending', approved: 'pending', rejected: 'warning', printed: 'success' } as const;

export function PaperStatusPill({ status }: { status: PaperStatus }) {
    return <StatusPill variant={VARIANT[status]}>{STATUS_LABEL[status]}</StatusPill>;
}

export function NeededBy({ date, past }: { date: string; past: boolean }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            {date}
            {past && <StatusPill variant="warning">Past needed-by date</StatusPill>}
        </span>
    );
}
