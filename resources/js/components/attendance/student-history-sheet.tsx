import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { STATUS_LABELS } from '@/lib/attendance-register';
import { formatDate } from '@/lib/dates';
import { type AttendanceStatus, type HistoryRow, type StudentHistory } from '@/types/attendance';
import { CalendarX2 } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

interface Props {
    /** The student to show, or null when the sheet is closed. */
    student: { id: number; name: string } | null;
    onClose: () => void;
}

type Load = { kind: 'loading' } | { kind: 'error'; message: string } | { kind: 'ready' };

const STATUS_CLASS: Record<AttendanceStatus, string> = {
    present: 'bg-success-bg text-success',
    absent: 'bg-destructive/10 text-destructive',
    late: 'bg-warning-bg text-warning',
    excused: 'bg-info-bg text-info',
};

async function fetchPage(id: number, page: number): Promise<StudentHistory> {
    const response = await fetch(`/attendance/students/${id}/history?page=${page}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (response.status === 403) {
        throw new Error('You may not see this student’s attendance.');
    }
    if (!response.ok) {
        throw new Error('The history could not be loaded. Try again.');
    }

    return (await response.json()) as StudentHistory;
}

/** One student's attendance, newest first, opened from a register row or the dashboard. Reads only. */
export function StudentHistorySheet({ student, onClose }: Props) {
    const [data, setData] = useState<StudentHistory | null>(null);
    const [rows, setRows] = useState<HistoryRow[]>([]);
    const [load, setLoad] = useState<Load>({ kind: 'loading' });
    const [more, setMore] = useState(false);
    const id = student?.id;

    const open = useCallback(
        async (page: number) => {
            if (id === undefined) {
                return;
            }
            if (page === 1) {
                setLoad({ kind: 'loading' });
            } else {
                setMore(true);
            }
            try {
                const next = await fetchPage(id, page);
                setData(next);
                setRows((r) => (page === 1 ? next.rows : [...r, ...next.rows]));
                setLoad({ kind: 'ready' });
            } catch (e) {
                setLoad({ kind: 'error', message: e instanceof Error ? e.message : 'The history could not be loaded.' });
            } finally {
                setMore(false);
            }
        },
        [id],
    );

    useEffect(() => {
        setData(null);
        setRows([]);
        void open(1);
    }, [open]);

    return (
        <Sheet open={student !== null} onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="flex w-full flex-col gap-0 sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>{student?.name ?? 'Attendance history'}</SheetTitle>
                    <SheetDescription>
                        Newest first. You see only the classes you may open.
                        {data ? ` Admission number ${data.student.admission_number}.` : ''}
                    </SheetDescription>
                </SheetHeader>

                <div className="flex-1 overflow-y-auto px-4 pb-4" aria-busy={load.kind === 'loading'}>
                    {load.kind === 'loading' && (
                        <div>
                            <p role="status" className="sr-only">
                                Loading attendance history
                            </p>
                            <div aria-hidden className="space-y-3">
                                {[0, 1, 2, 3, 4].map((i) => (
                                    <Skeleton key={i} className="h-12 motion-reduce:animate-none" />
                                ))}
                            </div>
                        </div>
                    )}
                    {load.kind === 'error' && <ErrorState message={load.message} onRetry={() => void open(1)} />}
                    {load.kind === 'ready' && data && (
                        <>
                            <dl className="mb-4 grid grid-cols-4 gap-2 text-center" aria-label="Totals">
                                {(Object.keys(STATUS_LABELS) as AttendanceStatus[]).map((s) => (
                                    <div key={s} className="rounded-md border p-2">
                                        <dt className="text-muted-foreground text-xs">{STATUS_LABELS[s]}</dt>
                                        <dd className="text-lg font-semibold tabular-nums">{data.summary[s]}</dd>
                                    </div>
                                ))}
                            </dl>
                            {rows.length === 0 ? (
                                <EmptyState
                                    title="No attendance recorded"
                                    description="Nothing has been recorded for this student yet."
                                    icon={CalendarX2}
                                />
                            ) : (
                                <ul className="divide-y rounded-lg border" aria-label="Attendance by day">
                                    {rows.map((r) => (
                                        <li key={`${r.date}-${r.class_name}`} className="flex items-start justify-between gap-3 p-3">
                                            <div className="min-w-0">
                                                <p className="text-sm font-medium">{formatDate(r.date)}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {r.class_name}
                                                    {r.recorded_by ? ` · ${r.recorded_by}` : ''}
                                                </p>
                                                {r.note && <p className="mt-1 text-sm break-words">{r.note}</p>}
                                            </div>
                                            <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium ${STATUS_CLASS[r.status]}`}>
                                                {STATUS_LABELS[r.status]}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {data.has_more && (
                                <Button
                                    variant="outline"
                                    className="mt-4 w-full max-md:h-11"
                                    disabled={more}
                                    onClick={() => void open(data.page + 1)}
                                >
                                    {more && <InlineSpinner />} {more ? 'Loading…' : 'Show older days'}
                                </Button>
                            )}
                            {data.capped && !data.has_more && (
                                <p className="text-muted-foreground mt-3 text-xs">Only the latest days are listed here.</p>
                            )}
                        </>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
