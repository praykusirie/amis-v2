import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass, type Student, type StudentSubject, type Subject } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

interface SubjectOption {
    id: number;
    name: string;
    code: string | null;
}

interface StudentOption {
    id: number;
    first_name: string;
    last_name: string;
}

interface ClassWithSection extends Omit<SchoolClass, 'year_group'> {
    display_name: string;
    year_group: { id: number; name: string; section: { name: string } };
}

interface Props {
    schoolClass: ClassWithSection;
    students: StudentOption[];
    optionalSubjects: SubjectOption[];
    assignments: (StudentSubject & { student: Student; subject: Subject })[];
    academicYears: AcademicYear[];
    filters: { academic_year_id: string | number | null };
    canAssign: boolean;
}

export default function StudentSubjectsIndex({ schoolClass, students, optionalSubjects, assignments, academicYears, filters, canAssign }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Optional Subjects', href: '/student-subjects' },
        { title: schoolClass.display_name, href: `/classes/${schoolClass.id}/student-subjects` },
    ];

    const { data, setData, post, errors, processing, reset } = useForm({
        student_id: '',
        subject_id: '',
        academic_year_id: filters.academic_year_id ? String(filters.academic_year_id) : '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(`/classes/${schoolClass.id}/student-subjects`, { onSuccess: () => reset() });
    }

    const [pending, setPending] = useState<StudentSubject | null>(null);

    function handleRemove(ss: StudentSubject) {
        setPending(ss);
    }

    function handleYearFilter(value: string) {
        router.get(`/classes/${schoolClass.id}/student-subjects`, value ? { academic_year_id: value } : {}, { preserveState: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Optional Subjects — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Optional Subjects — {schoolClass.display_name}</h1>
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/student-subjects">All Classes</Link>
                    </Button>
                </div>

                <div className="mb-4 max-w-xs">
                    <Select onValueChange={handleYearFilter} defaultValue={filters.academic_year_id ? String(filters.academic_year_id) : ''}>
                        <SelectTrigger>
                            <SelectValue placeholder="Filter by year" />
                        </SelectTrigger>
                        <SelectContent>
                            {academicYears.map((y) => (
                                <SelectItem key={y.id} value={String(y.id)}>
                                    {y.year_label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {assignments.length === 0 ? (
                    <p className="text-muted-foreground mb-6 text-sm">No optional subject enrolments for this class and year.</p>
                ) : (
                    <div className="mb-6 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Student</TableHead>
                                    <TableHead>Subject</TableHead>
                                    {canAssign && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignments.map((ss) => (
                                    <TableRow key={ss.id}>
                                        <TableCell className="font-medium">
                                            {ss.student?.last_name}, {ss.student?.first_name}
                                        </TableCell>
                                        <TableCell>{ss.subject?.name ?? '—'}</TableCell>
                                        {canAssign && (
                                            <TableCell>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => handleRemove(ss)}>
                                                    Remove
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {canAssign && (
                    <form onSubmit={submit} className="max-w-md space-y-4 border-t pt-4">
                        <h2 className="font-medium">Enrol Student in Optional Subject</h2>

                        <div className="space-y-1">
                            <Label htmlFor="ss_student_id">Student</Label>
                            <Select onValueChange={(v) => setData('student_id', v)}>
                                <SelectTrigger id="ss_student_id">
                                    <SelectValue placeholder="Select student" />
                                </SelectTrigger>
                                <SelectContent>
                                    {students.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.last_name}, {s.first_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.student_id} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="ss_subject_id">Subject</Label>
                            <Select onValueChange={(v) => setData('subject_id', v)}>
                                <SelectTrigger id="ss_subject_id">
                                    <SelectValue placeholder="Select subject" />
                                </SelectTrigger>
                                <SelectContent>
                                    {optionalSubjects.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                            {s.code ? ` (${s.code})` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.subject_id} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="ss_year_id">Academic Year</Label>
                            <Select defaultValue={data.academic_year_id} onValueChange={(v) => setData('academic_year_id', v)}>
                                <SelectTrigger id="ss_year_id">
                                    <SelectValue placeholder="Select year" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.year_label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.academic_year_id} />
                        </div>

                        <InputError message={(errors as Record<string, string>).assignment} />

                        <Button type="submit" disabled={processing}>
                            Enrol
                        </Button>
                    </form>
                )}
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Remove ${pending?.subject?.name ?? 'this subject'} for ${pending?.student?.first_name ?? 'this student'}?`}
                description="The student will no longer take this subject this year. You can add it again later."
                confirmLabel="Remove subject"
                cancelLabel="Keep subject"
                destructive
                onConfirm={() => inertiaAction('delete', `/classes/${schoolClass.id}/student-subjects/${pending!.id}`)}
            />
        </AppLayout>
    );
}
