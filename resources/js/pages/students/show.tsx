import InputError from '@/components/input-error';
import { StudentSubjectsCard, type SubjectsCard } from '@/components/student-subjects-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Guardian, type GuardianMatch, type Student } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    student: Student;
    canEdit: boolean;
    canSubmitLeave: boolean;
    canManageGuardians: boolean;
    subjectsCard: SubjectsCard | null;
    guardianMatch?: GuardianMatch | null;
}

export default function StudentShow({ student, canEdit, canSubmitLeave, canManageGuardians, subjectsCard, guardianMatch }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Students', href: '/students' },
        { title: `${student.last_name}, ${student.first_name}`, href: `/students/${student.id}` },
    ];

    const { errors: pageErrors } = usePage().props as { errors: Record<string, string> };
    const [showGuardianForm, setShowGuardianForm] = useState(!!guardianMatch);

    const leaveForm = useForm({
        leave_date: '',
        reason: '',
    });

    const guardianForm = useForm({
        full_name: '',
        phone: '',
        whatsapp: '',
        email: '',
        preferred_channel: 'sms' as 'sms' | 'whatsapp' | 'email',
        relation: 'Parent/Guardian',
        is_primary: false,
        receive_reports: true,
        address: '',
        occupation: '',
        notes: '',
        student_id: student.id,
        confirm_match_id: null as number | null,
    });

    function handleGuardianSubmit(e: React.FormEvent) {
        e.preventDefault();
        guardianForm.post('/guardians', { preserveState: true });
    }

    function handleLinkInstead(e: React.FormEvent) {
        e.preventDefault();
        router.post(`/students/${student.id}/guardians`, {
            guardian_id: guardianMatch!.id,
            relation: guardianForm.data.relation,
            is_primary: guardianForm.data.is_primary,
            receive_reports: guardianForm.data.receive_reports,
        });
    }

    function handleCreateAnyway() {
        router.post('/guardians', { ...guardianForm.data, confirm_match_id: guardianMatch!.id }, { preserveState: true });
    }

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

                {subjectsCard && <StudentSubjectsCard card={subjectsCard} />}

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
                            <Button variant="outline" size="sm" onClick={() => setShowGuardianForm((v) => !v)}>
                                {showGuardianForm ? 'Cancel' : 'Add new guardian'}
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

                    {/* Guardian match conflict */}
                    {guardianMatch && (
                        <div className="bg-muted mt-4 rounded-md border p-4">
                            <p className="mb-3 text-sm font-medium">
                                A guardian named <strong>{guardianMatch.name}</strong> with {guardianMatch.masked_phone ?? guardianMatch.masked_email}{' '}
                                is already in the system.
                            </p>
                            <div className="mb-3 grid grid-cols-2 gap-3">
                                <div>
                                    <Label htmlFor="link_relation">Relation</Label>
                                    <Input
                                        id="link_relation"
                                        value={guardianForm.data.relation}
                                        onChange={(e) => guardianForm.setData('relation', e.target.value)}
                                    />
                                </div>
                                <div className="flex items-end gap-4">
                                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={guardianForm.data.is_primary}
                                            onChange={(e) => guardianForm.setData('is_primary', e.target.checked)}
                                        />
                                        Primary contact
                                    </label>
                                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={guardianForm.data.receive_reports}
                                            onChange={(e) => guardianForm.setData('receive_reports', e.target.checked)}
                                        />
                                        Receives reports
                                    </label>
                                </div>
                            </div>
                            <div className="flex gap-2">
                                <Button type="button" size="sm" onClick={handleLinkInstead}>
                                    Link this guardian instead
                                </Button>
                                <Button variant="outline" size="sm" onClick={handleCreateAnyway} disabled={guardianForm.processing}>
                                    Create new anyway
                                </Button>
                            </div>
                        </div>
                    )}

                    {/* Add new guardian form */}
                    {showGuardianForm && !guardianMatch && (
                        <form onSubmit={handleGuardianSubmit} className="mt-4 space-y-3 rounded-md border p-4">
                            <h3 className="text-sm font-medium">New guardian</h3>
                            <InputError message={pageErrors.match} />
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="gf_full_name">Full name *</Label>
                                    <Input
                                        id="gf_full_name"
                                        value={guardianForm.data.full_name}
                                        onChange={(e) => guardianForm.setData('full_name', e.target.value)}
                                        required
                                    />
                                    <InputError message={guardianForm.errors.full_name} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_relation">Relation *</Label>
                                    <Input
                                        id="gf_relation"
                                        value={guardianForm.data.relation}
                                        onChange={(e) => guardianForm.setData('relation', e.target.value)}
                                        placeholder="Mother / Father / Guardian"
                                        required
                                    />
                                    <InputError message={guardianForm.errors.relation} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_phone">Phone</Label>
                                    <Input
                                        id="gf_phone"
                                        value={guardianForm.data.phone}
                                        onChange={(e) => guardianForm.setData('phone', e.target.value)}
                                    />
                                    <InputError message={guardianForm.errors.phone} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_whatsapp">WhatsApp</Label>
                                    <Input
                                        id="gf_whatsapp"
                                        value={guardianForm.data.whatsapp}
                                        onChange={(e) => guardianForm.setData('whatsapp', e.target.value)}
                                    />
                                    <InputError message={guardianForm.errors.whatsapp} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_email">Email</Label>
                                    <Input
                                        id="gf_email"
                                        type="email"
                                        value={guardianForm.data.email}
                                        onChange={(e) => guardianForm.setData('email', e.target.value)}
                                    />
                                    <InputError message={guardianForm.errors.email} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_channel">Preferred channel *</Label>
                                    <Select
                                        value={guardianForm.data.preferred_channel}
                                        onValueChange={(v) => guardianForm.setData('preferred_channel', v as 'sms' | 'whatsapp' | 'email')}
                                    >
                                        <SelectTrigger id="gf_channel">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="sms">SMS</SelectItem>
                                            <SelectItem value="whatsapp">WhatsApp</SelectItem>
                                            <SelectItem value="email">Email</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={guardianForm.errors.preferred_channel} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_occupation">Occupation</Label>
                                    <Input
                                        id="gf_occupation"
                                        value={guardianForm.data.occupation}
                                        onChange={(e) => guardianForm.setData('occupation', e.target.value)}
                                    />
                                    <InputError message={guardianForm.errors.occupation} />
                                </div>
                                <div>
                                    <Label htmlFor="gf_address">Address</Label>
                                    <Input
                                        id="gf_address"
                                        value={guardianForm.data.address}
                                        onChange={(e) => guardianForm.setData('address', e.target.value)}
                                    />
                                    <InputError message={guardianForm.errors.address} />
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="gf_notes">Notes</Label>
                                <Textarea
                                    id="gf_notes"
                                    value={guardianForm.data.notes}
                                    onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => guardianForm.setData('notes', e.target.value)}
                                    rows={2}
                                />
                                <InputError message={guardianForm.errors.notes} />
                            </div>
                            <div className="flex items-center gap-4">
                                <label className="flex cursor-pointer items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={guardianForm.data.is_primary}
                                        onChange={(e) => guardianForm.setData('is_primary', e.target.checked)}
                                    />
                                    Primary contact
                                </label>
                                <label className="flex cursor-pointer items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={guardianForm.data.receive_reports}
                                        onChange={(e) => guardianForm.setData('receive_reports', e.target.checked)}
                                    />
                                    Receives reports
                                </label>
                            </div>
                            <Button type="submit" size="sm" disabled={guardianForm.processing}>
                                Save guardian
                            </Button>
                        </form>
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
