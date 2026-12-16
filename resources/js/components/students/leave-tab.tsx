import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { FormActions, GoBackContext } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { TextField } from '@/components/form/text-field';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/dates';
import { LEAVE_LABEL, LEAVE_VARIANT } from '@/lib/labels';
import { type Student, type StudentLeaveRequest } from '@/types';
import { useForm } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { useState } from 'react';

const COLUMNS: Column<StudentLeaveRequest>[] = [
    { id: 'leave_date', header: 'Last day', cell: (r) => formatDate(r.leave_date) },
    { id: 'reason', header: 'Reason', cell: (r) => r.reason },
    {
        id: 'status',
        header: 'Status',
        cell: (r) => <StatusPill variant={LEAVE_VARIANT[r.status]}>{LEAVE_LABEL[r.status]}</StatusPill>,
    },
    { id: 'requester', header: 'Requested by', cell: (r) => r.requester?.name ?? '—' },
    { id: 'reviewer', header: 'Reviewed by', cell: (r) => r.reviewer?.name ?? '—' },
    { id: 'note', header: 'Review note', cell: (r) => r.review_note ?? '—' },
];

function mobileCard(r: StudentLeaveRequest) {
    return (
        <div className="space-y-2 text-sm">
            <div className="flex items-center justify-between gap-2">
                <p className="font-medium">{formatDate(r.leave_date)}</p>
                <StatusPill variant={LEAVE_VARIANT[r.status]}>{LEAVE_LABEL[r.status]}</StatusPill>
            </div>
            <p>{r.reason}</p>
            <p className="text-muted-foreground text-xs">
                Requested by {r.requester?.name ?? '—'}
                {r.reviewer && ` · Reviewed by ${r.reviewer.name}`}
            </p>
            {r.review_note && <p className="text-muted-foreground text-xs">Note: {r.review_note}</p>}
        </div>
    );
}

/** "Withdrawal" tab: history, plus the request form in a Dialog (2 fields). Approval happens in the review screen. */
export function LeaveTab({
    student,
    canSubmitLeave,
    canReviewLeave,
    onSaved,
}: {
    student: Student;
    canSubmitLeave: boolean;
    /** Only reviewers get the review note from the server; everyone else's column is hidden, not empty. */
    canReviewLeave: boolean;
    onSaved: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [discard, setDiscard] = useState(false);
    const form = useForm({ leave_date: '', reason: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const canRequest = canSubmitLeave && student.status === 'active';

    function close() {
        setOpen(false);
        form.reset();
        form.clearErrors();
    }

    function done() {
        close();
        onSaved();
    }

    function requestClose() {
        if (form.isDirty) setDiscard(true);
        else close();
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.post(`/students/${student.id}/leave-requests`, { preserveScroll: true, onSuccess: done });
    }

    const trigger = canRequest && (
        <Button variant="outline" onClick={() => setOpen(true)} className="max-md:h-11">
            <CalendarPlus aria-hidden /> Request withdrawal
        </Button>
    );

    return (
        <section aria-label="Withdrawal" className="space-y-4">
            {canRequest && student.leave_requests && student.leave_requests.length > 0 && <div className="flex justify-end">{trigger}</div>}

            <DataTable
                caption="Withdrawal requests"
                columns={canReviewLeave ? COLUMNS : COLUMNS.filter((c) => c.id !== 'note')}
                rows={student.leave_requests ?? []}
                getRowKey={(r) => r.id}
                mobileCard={mobileCard}
                empty={{
                    title: 'No withdrawal requests',
                    description: canRequest ? 'Request a withdrawal when this student is leaving the school for good.' : 'None yet.',
                    action: trigger || undefined,
                }}
            />

            <Dialog open={open} onOpenChange={(o) => (o ? setOpen(true) : requestClose())}>
                <DialogContent>
                    <GoBackContext.Provider value={requestClose}>
                        <form onSubmit={submit} noValidate className="space-y-4">
                            <DialogHeader>
                                <DialogTitle>Request withdrawal for {student.first_name}</DialogTitle>
                                <DialogDescription>
                                    Staff who review withdrawals will see this request. Approving it closes the class place.
                                </DialogDescription>
                            </DialogHeader>
                            <TextField
                                id="leave_date"
                                label="Last day at school"
                                type="date"
                                required
                                value={form.data.leave_date}
                                onChange={(v) => form.setData('leave_date', v)}
                                error={errors.leave_date}
                            />
                            <FormField id="reason" label="Reason" required error={errors.reason}>
                                <Textarea
                                    rows={3}
                                    value={form.data.reason}
                                    onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => form.setData('reason', e.target.value)}
                                />
                            </FormField>
                            {errors.leave && (
                                <p role="alert" className="text-destructive text-sm">
                                    {errors.leave}
                                </p>
                            )}
                            <FormActions processing={form.processing} submitLabel="Submit request" processingLabel="Submitting…" />
                        </form>
                    </GoBackContext.Provider>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={discard}
                onOpenChange={setDiscard}
                title="Discard this request?"
                description="What you typed will be lost."
                confirmLabel="Discard"
                cancelLabel="Keep editing"
                destructive
                onConfirm={close}
            />
        </section>
    );
}
