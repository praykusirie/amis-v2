import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type StudentLeaveRequest } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    requests: StudentLeaveRequest[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: '/students' },
    { title: 'Leave Requests', href: '/students/leave-requests' },
];

function ReviewRow({ request }: { request: StudentLeaveRequest }) {
    const [open, setOpen] = useState(false);

    const approveForm = useForm({ review_note: '' });
    const rejectForm = useForm({ review_note: '' });

    function handleApprove(e: React.FormEvent) {
        e.preventDefault();
        approveForm.post(`/students/leave-requests/${request.id}/approve`, {
            onSuccess: () => setOpen(false),
        });
    }

    function handleReject(e: React.FormEvent) {
        e.preventDefault();
        rejectForm.post(`/students/leave-requests/${request.id}/reject`, {
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <>
            <TableRow>
                <TableCell>
                    <Link href={`/students/${request.student_id}`} className="font-medium hover:underline">
                        {request.student?.last_name}, {request.student?.first_name}
                    </Link>
                </TableCell>
                <TableCell>{request.school_class?.display_name ?? '—'}</TableCell>
                <TableCell>{new Date(request.leave_date).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' })}</TableCell>
                <TableCell className="max-w-xs truncate">{request.reason}</TableCell>
                <TableCell>{request.requester?.name ?? '—'}</TableCell>
                <TableCell>
                    <Button variant="outline" size="sm" onClick={() => setOpen((v) => !v)}>
                        Review
                    </Button>
                </TableCell>
            </TableRow>
            {open && (
                <TableRow>
                    <TableCell colSpan={6} className="bg-muted/40 pb-4">
                        <div className="flex flex-col gap-4 sm:flex-row">
                            <form onSubmit={handleApprove} className="flex-1 space-y-2">
                                <Label htmlFor={`approve_note_${request.id}`}>Approve – note (optional)</Label>
                                <Input
                                    id={`approve_note_${request.id}`}
                                    value={approveForm.data.review_note}
                                    onChange={(e) => approveForm.setData('review_note', e.target.value)}
                                    placeholder="Optional note"
                                />
                                <InputError message={approveForm.errors.review_note} />
                                <Button type="submit" size="sm" disabled={approveForm.processing}>
                                    Approve
                                </Button>
                            </form>

                            <form onSubmit={handleReject} className="flex-1 space-y-2">
                                <Label htmlFor={`reject_note_${request.id}`}>
                                    Reject – note <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id={`reject_note_${request.id}`}
                                    value={rejectForm.data.review_note}
                                    onChange={(e) => rejectForm.setData('review_note', e.target.value)}
                                    placeholder="Required reason"
                                    required
                                />
                                <InputError message={rejectForm.errors.review_note} />
                                <Button type="submit" size="sm" variant="destructive" disabled={rejectForm.processing}>
                                    Reject
                                </Button>
                            </form>
                        </div>
                        <InputError
                            message={
                                (approveForm.errors as Record<string, string | undefined>).leave ??
                                (rejectForm.errors as Record<string, string | undefined>).leave
                            }
                        />
                    </TableCell>
                </TableRow>
            )}
        </>
    );
}

export default function LeaveRequestsIndex({ requests }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pending Leave Requests" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-4 text-xl font-semibold">Pending Leave Requests</h1>

                {requests.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No pending leave requests.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Student</TableHead>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Leave Date</TableHead>
                                    <TableHead>Reason</TableHead>
                                    <TableHead>Requested By</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {requests.map((r) => (
                                    <ReviewRow key={r.id} request={r} />
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
