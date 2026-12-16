import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { FilterBar } from '@/components/filter-bar';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { type BreadcrumbItem, type LeaveRequestStatus, type Paginated, type StudentLeaveRequest } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

type StatusFilter = LeaveRequestStatus | 'all';

interface Props {
    requests: Paginated<StudentLeaveRequest>;
    filters: { status: StatusFilter };
}

type Decision = 'approve' | 'reject';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: '/students' },
    { title: 'Withdrawal requests', href: '/students/leave-requests' },
];

const STATUS_LABEL: Record<LeaveRequestStatus, string> = { pending: 'Pending', approved: 'Approved', rejected: 'Rejected' };
const STATUS_VARIANT = { pending: 'pending', approved: 'success', rejected: 'error' } as const;

function studentName(r: StudentLeaveRequest): string {
    return r.student ? `${r.student.last_name}, ${r.student.first_name}` : 'Unknown student';
}

function ReviewDialog({ request, onClose }: { request: StudentLeaveRequest | null; onClose: () => void }) {
    const [decision, setDecision] = useState<Decision | null>(null);
    const form = useForm({ review_note: '' });
    const errors = form.errors as Record<string, string | undefined>;

    function close() {
        setDecision(null);
        form.reset();
        form.clearErrors();
        onClose();
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        if (!request || !decision) return;
        form.post(`/leave-requests/${request.id}/${decision}`, { preserveScroll: true, onSuccess: close });
    }

    const name = request?.student ? `${request.student.first_name} ${request.student.last_name}` : 'this student';
    const className = request?.school_class?.display_name;
    const date = formatDate(request?.leave_date);

    return (
        <Dialog open={!!request} onOpenChange={(o) => !o && close()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Review withdrawal request for {name}</DialogTitle>
                        <DialogDescription>
                            Last day at school: {date}. Reason given: {request?.reason}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <Label id="decision-label">Your decision</Label>
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            aria-labelledby="decision-label"
                            value={decision ?? ''}
                            onValueChange={(v) => setDecision((v as Decision) || null)}
                            className="w-full"
                        >
                            <ToggleGroupItem value="approve" className="flex-1 max-md:h-11">
                                Approve
                            </ToggleGroupItem>
                            <ToggleGroupItem value="reject" className="flex-1 max-md:h-11">
                                Reject
                            </ToggleGroupItem>
                        </ToggleGroup>
                    </div>

                    {!decision && <p className="text-muted-foreground text-sm">Choose approve or reject to continue.</p>}

                    {decision && (
                        <>
                            <p className="text-sm" role="status">
                                {decision === 'approve'
                                    ? `Approving withdraws ${name}: their class place${className ? ` in ${className}` : ''} is closed and they are marked as left on ${date}. They will no longer appear in class lists.`
                                    : `${name} stays enrolled. The reason you give is kept with the request.`}
                            </p>

                            <div className="space-y-1">
                                <Label htmlFor="review_note">
                                    {decision === 'approve' ? (
                                        'Note (optional)'
                                    ) : (
                                        <>
                                            Reason for rejecting <span aria-hidden>*</span>
                                        </>
                                    )}
                                </Label>
                                <Textarea
                                    id="review_note"
                                    value={form.data.review_note}
                                    onChange={(e) => form.setData('review_note', e.target.value)}
                                    required={decision === 'reject'}
                                    aria-required={decision === 'reject'}
                                    aria-invalid={!!errors.review_note}
                                    rows={3}
                                />
                                <InputError message={errors.review_note} />
                            </div>
                            <InputError message={errors.leave} />
                        </>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close} className="max-md:h-11">
                            Cancel
                        </Button>
                        {decision && (
                            <Button type="submit" disabled={form.processing} className="max-md:h-11">
                                {form.processing ? 'Saving…' : decision === 'approve' ? 'Approve withdrawal' : 'Reject withdrawal'}
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function LeaveRequestsIndex({ requests, filters }: Props) {
    const { busy, visit } = useTableQuery('/students/leave-requests', { status: filters.status });
    const [reviewing, setReviewing] = useState<StudentLeaveRequest | null>(null);
    const isFiltered = filters.status !== 'pending';
    const clear = () => visit({ status: undefined });

    const status = (r: StudentLeaveRequest) => <StatusPill variant={STATUS_VARIANT[r.status]}>{STATUS_LABEL[r.status]}</StatusPill>;
    const decision = (r: StudentLeaveRequest) =>
        r.status === 'pending'
            ? '—'
            : [r.reviewer?.name && `By ${r.reviewer.name}`, formatDate(r.reviewed_at), r.review_note].filter(Boolean).join(' · ');

    const columns: Column<StudentLeaveRequest>[] = [
        {
            id: 'student',
            header: 'Student',
            cell: (r) => (
                <Link href={`/students/${r.student_id}`} className="block rounded-sm hover:underline">
                    <PersonCell name={studentName(r)} secondary={r.school_class?.display_name} />
                </Link>
            ),
        },
        { id: 'date', header: 'Last day', cell: (r) => formatDate(r.leave_date) },
        { id: 'reason', header: 'Reason', cell: (r) => <span className="line-clamp-2 max-w-xs">{r.reason}</span> },
        { id: 'by', header: 'Requested by', cell: (r) => r.requester?.name ?? '—' },
        { id: 'status', header: 'Status', cell: status },
        { id: 'decision', header: 'Decision', cell: (r) => <span className="line-clamp-2 max-w-xs">{decision(r)}</span> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Withdrawal requests" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Withdrawal requests" description="Requests to take a student off the roll. Pending ones are shown first." />

                <FilterBar hasActiveFilters={isFiltered} onClear={clear} count={requests.total} noun="request">
                    <Select value={filters.status} onValueChange={(v) => visit({ status: v === 'pending' ? undefined : v })}>
                        <SelectTrigger className="w-full sm:w-48" aria-label="Filter by status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="pending">Pending</SelectItem>
                            <SelectItem value="approved">Approved</SelectItem>
                            <SelectItem value="rejected">Rejected</SelectItem>
                            <SelectItem value="all">All statuses</SelectItem>
                        </SelectContent>
                    </Select>
                </FilterBar>

                <DataTable
                    caption="Withdrawal requests"
                    columns={columns}
                    rows={requests.data}
                    getRowKey={(r) => r.id}
                    busy={busy}
                    pagination={requests}
                    noun="requests"
                    actions={(r) =>
                        r.status === 'pending' ? (
                            <RowActions label={studentName(r)} actions={[{ label: 'Review', onSelect: () => setReviewing(r) }]} />
                        ) : null
                    }
                    mobileCard={(r) => (
                        <div className="space-y-2">
                            <Link href={`/students/${r.student_id}`} className="block rounded-sm hover:underline">
                                <PersonCell name={studentName(r)} secondary={r.school_class?.display_name} />
                            </Link>
                            <p className="text-sm">
                                Last day {formatDate(r.leave_date)}. <span className="text-muted-foreground">{r.reason}</span>
                            </p>
                            <p className="text-muted-foreground text-sm">Requested by {r.requester?.name ?? '—'}</p>
                            {status(r)}
                            {r.status !== 'pending' && <p className="text-muted-foreground text-sm">{decision(r)}</p>}
                        </div>
                    )}
                    empty={
                        isFiltered
                            ? {
                                  title: 'No requests with this status',
                                  description: 'Try another status or go back to pending requests.',
                                  onClearFilters: clear,
                              }
                            : {
                                  title: 'No pending withdrawal requests',
                                  description: 'Requests appear here when a teacher asks for a student to be withdrawn from the school.',
                              }
                    }
                />
            </div>

            <ReviewDialog request={reviewing} onClose={() => setReviewing(null)} />
        </AppLayout>
    );
}
