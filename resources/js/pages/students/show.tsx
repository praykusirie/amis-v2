import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Guardian, type Student } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    student: Student;
    canEdit: boolean;
    canSubmitLeave: boolean;
    canManageGuardians: boolean;
}

export default function StudentShow({ student, canEdit, canSubmitLeave, canManageGuardians }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Students', href: '/students' },
        { title: `${student.last_name}, ${student.first_name}`, href: `/students/${student.id}` },
    ];

    const leaveForm = useForm({
        leave_date: '',
        reason: '',
    });

    function handleLeaveSubmit(e: React.FormEvent) {
        e.preventDefault();
        leaveForm.post(`/students/${student.id}/leave-requests`);
    }

    const activeEnrollment = student.active_enrollment;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${student.last_name}, ${student.first_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">
                        {student.last_name}, {student.first_name}
                        {student.preferred_name && <span className="text-muted-foreground ml-1 font-normal">({student.preferred_name})</span>}
                    </h1>
                    <div className="flex gap-2">
                        {canEdit && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/students/${student.id}/edit`}>Edit</Link>
                            </Button>
                        )}
                        {canEdit && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/students/${student.id}/photo`}>Photo</Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Profile */}
                <div className="mb-6 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                    <div>
                        <span className="text-muted-foreground">Admission No</span>
                        <p className="font-mono font-medium">{student.admission_number}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Date of Birth</span>
                        <p>{new Date(student.date_of_birth).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' })}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Gender</span>
                        <p>{student.gender === 'M' ? 'Male' : 'Female'}</p>
                    </div>
                    <div>
                        <span className="text-muted-foreground">Nationality</span>
                        <p>{student.nationality}</p>
                    </div>
                    {student.house && (
                        <div>
                            <span className="text-muted-foreground">House</span>
                            <p>{student.house}</p>
                        </div>
                    )}
                    <div>
                        <span className="text-muted-foreground">Status</span>
                        <p>{student.status === 'active' ? <Badge variant="default">Active</Badge> : <Badge variant="secondary">Left</Badge>}</p>
                    </div>
                    {activeEnrollment && (
                        <div>
                            <span className="text-muted-foreground">Class</span>
                            <p>{activeEnrollment.school_class?.display_name ?? '—'}</p>
                        </div>
                    )}
                    {student.left_at && (
                        <div>
                            <span className="text-muted-foreground">Left On</span>
                            <p>{new Date(student.left_at).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' })}</p>
                        </div>
                    )}
                    {student.left_reason && (
                        <div className="col-span-2">
                            <span className="text-muted-foreground">Left Reason</span>
                            <p>{student.left_reason}</p>
                        </div>
                    )}
                </div>

                {/* Enrollment history */}
                {student.enrollments && student.enrollments.length > 0 && (
                    <div className="mb-6">
                        <h2 className="mb-2 font-medium">Enrollment History</h2>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Year</TableHead>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>From</TableHead>
                                    <TableHead>To</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {student.enrollments.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell>{e.academic_year?.year_label ?? '—'}</TableCell>
                                        <TableCell>{e.school_class?.display_name ?? '—'}</TableCell>
                                        <TableCell className="capitalize">{e.status}</TableCell>
                                        <TableCell>
                                            {new Date(e.starts_on).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' })}
                                        </TableCell>
                                        <TableCell>
                                            {e.ends_on ? new Date(e.ends_on).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' }) : '—'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {/* Leave requests */}
                {student.leave_requests && student.leave_requests.length > 0 && (
                    <div className="mb-6">
                        <h2 className="mb-2 font-medium">Leave Requests</h2>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Leave Date</TableHead>
                                    <TableHead>Reason</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Requested By</TableHead>
                                    <TableHead>Reviewed By</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {student.leave_requests.map((lr) => (
                                    <TableRow key={lr.id}>
                                        <TableCell>
                                            {new Date(lr.leave_date).toLocaleDateString('en-TZ', { timeZone: 'Africa/Dar_es_Salaam' })}
                                        </TableCell>
                                        <TableCell>{lr.reason}</TableCell>
                                        <TableCell className="capitalize">
                                            {lr.status === 'pending' && <Badge variant="outline">Pending</Badge>}
                                            {lr.status === 'approved' && <Badge variant="default">Approved</Badge>}
                                            {lr.status === 'rejected' && <Badge variant="destructive">Rejected</Badge>}
                                        </TableCell>
                                        <TableCell>{lr.requester?.name ?? '—'}</TableCell>
                                        <TableCell>{lr.reviewer?.name ?? '—'}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {/* Guardians */}
                <div className="mb-6">
                    <div className="mb-2 flex items-center justify-between">
                        <h2 className="font-medium">Guardians</h2>
                        {canManageGuardians && (
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/students/${student.id}/guardians/search`}>Link Guardian</Link>
                            </Button>
                        )}
                    </div>
                    {student.guardians && student.guardians.length > 0 ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Relation</TableHead>
                                    <TableHead>Phone</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Primary</TableHead>
                                    {canManageGuardians && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {student.guardians.map((g: Guardian) => (
                                    <TableRow key={g.id}>
                                        <TableCell>
                                            {canManageGuardians ? (
                                                <Link href={`/guardians/${g.id}/edit`} className="underline">
                                                    {g.full_name}
                                                </Link>
                                            ) : (
                                                g.full_name
                                            )}
                                        </TableCell>
                                        <TableCell>{g.pivot?.relation ?? '—'}</TableCell>
                                        <TableCell>{g.phone ?? '—'}</TableCell>
                                        <TableCell>{g.email ?? '—'}</TableCell>
                                        <TableCell>{g.pivot?.is_primary ? 'Yes' : 'No'}</TableCell>
                                        {canManageGuardians && (
                                            <TableCell>
                                                <Link
                                                    href={`/students/${student.id}/guardians/${g.id}`}
                                                    method="delete"
                                                    as="button"
                                                    className="text-destructive text-sm"
                                                >
                                                    Unlink
                                                </Link>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    ) : (
                        <p className="text-muted-foreground text-sm">No guardians linked.</p>
                    )}
                </div>

                {/* Siblings (students sharing a guardian) */}
                {student.siblings && student.siblings.length > 0 && (
                    <div className="mb-6">
                        <h2 className="mb-2 font-medium">Siblings</h2>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Class</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {student.siblings.map((s: Student) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            <Link href={`/students/${s.id}`} className="underline">
                                                {s.last_name}, {s.first_name}
                                            </Link>
                                        </TableCell>
                                        <TableCell>{s.active_enrollment?.school_class?.display_name ?? '—'}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {/* Submit leave request */}
                {canSubmitLeave && student.status === 'active' && (
                    <form onSubmit={handleLeaveSubmit} className="max-w-lg space-y-4 border-t pt-6">
                        <h2 className="font-medium">Submit Leave Request</h2>
                        <div>
                            <Label htmlFor="leave_date">Leave Date</Label>
                            <Input
                                id="leave_date"
                                type="date"
                                value={leaveForm.data.leave_date}
                                onChange={(e) => leaveForm.setData('leave_date', e.target.value)}
                                required
                            />
                            <InputError message={leaveForm.errors.leave_date} />
                        </div>
                        <div>
                            <Label htmlFor="reason">Reason</Label>
                            <Textarea
                                id="reason"
                                value={leaveForm.data.reason}
                                onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => leaveForm.setData('reason', e.target.value)}
                                rows={3}
                                required
                            />
                            <InputError message={leaveForm.errors.reason} />
                        </div>
                        <InputError message={(leaveForm.errors as Record<string, string | undefined>).leave} />
                        <Button type="submit" disabled={leaveForm.processing}>
                            Submit Leave Request
                        </Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
