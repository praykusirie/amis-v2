import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass, type Subject, type TeacherAssignment, type User } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

interface TeacherOption {
    id: number;
    name: string;
    email: string;
}

interface SubjectOption {
    id: number;
    name: string;
    code: string | null;
    section_id: number;
}

interface ClassWithSection extends Omit<SchoolClass, 'year_group'> {
    display_name: string;
    year_group: { id: number; name: string; section: { name: string } };
}

interface Props {
    schoolClass: ClassWithSection;
    assignments: (TeacherAssignment & { user: User; subject: Subject; academic_year: AcademicYear })[];
    teachers: TeacherOption[];
    subjects: SubjectOption[];
    academicYears: AcademicYear[];
    filters: { academic_year_id: string | null };
    canManage: boolean;
}

export default function TeacherAssignmentsIndex({ schoolClass, assignments, teachers, subjects, academicYears, filters, canManage }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Teacher Assignments', href: '/teacher-assignments' },
        { title: schoolClass.display_name, href: `/classes/${schoolClass.id}/teacher-assignments` },
    ];

    const { data, setData, post, errors, processing, reset } = useForm({
        user_id: '',
        subject_id: '',
        academic_year_id: filters.academic_year_id ?? '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(`/classes/${schoolClass.id}/teacher-assignments`, { onSuccess: () => reset() });
    }

    const [pending, setPending] = useState<TeacherAssignment | null>(null);

    function handleRemove(ta: TeacherAssignment) {
        setPending(ta);
    }

    function handleYearFilter(value: string) {
        router.get(`/classes/${schoolClass.id}/teacher-assignments`, value ? { academic_year_id: value } : {}, { preserveState: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Teacher Assignments — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Teacher Assignments — {schoolClass.display_name}</h1>
                    <Button variant="outline" size="sm" asChild>
                        <Link href="/teacher-assignments">All Classes</Link>
                    </Button>
                </div>

                <div className="mb-4 max-w-xs">
                    <Select onValueChange={handleYearFilter} defaultValue={filters.academic_year_id ?? ''}>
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
                    <p className="text-muted-foreground mb-6 text-sm">No assignments for this class.</p>
                ) : (
                    <div className="mb-6 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Teacher</TableHead>
                                    <TableHead>Subject</TableHead>
                                    <TableHead>Year</TableHead>
                                    {canManage && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignments.map((ta) => (
                                    <TableRow key={ta.id}>
                                        <TableCell className="font-medium">{ta.user?.name ?? '—'}</TableCell>
                                        <TableCell>{ta.subject?.name ?? '—'}</TableCell>
                                        <TableCell>{ta.academic_year?.year_label ?? '—'}</TableCell>
                                        {canManage && (
                                            <TableCell>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => handleRemove(ta)}>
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

                {canManage && (
                    <form onSubmit={submit} className="max-w-md space-y-4 border-t pt-4">
                        <h2 className="font-medium">Assign Teacher</h2>

                        <div className="space-y-1">
                            <Label htmlFor="ta_user_id">Teacher</Label>
                            <Select onValueChange={(v) => setData('user_id', v)}>
                                <SelectTrigger id="ta_user_id">
                                    <SelectValue placeholder="Select teacher" />
                                </SelectTrigger>
                                <SelectContent>
                                    {teachers.map((t) => (
                                        <SelectItem key={t.id} value={String(t.id)}>
                                            {t.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>

                        <div className="space-y-1">
                            <Label htmlFor="ta_subject_id">Subject</Label>
                            <Select onValueChange={(v) => setData('subject_id', v)}>
                                <SelectTrigger id="ta_subject_id">
                                    <SelectValue placeholder="Select subject" />
                                </SelectTrigger>
                                <SelectContent>
                                    {subjects.map((s) => (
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
                            <Label htmlFor="ta_year_id">Academic Year</Label>
                            <Select defaultValue={data.academic_year_id} onValueChange={(v) => setData('academic_year_id', v)}>
                                <SelectTrigger id="ta_year_id">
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
                            Assign
                        </Button>
                    </form>
                )}
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Remove ${pending?.user?.name ?? 'this teacher'} from ${pending?.subject?.name ?? 'this subject'}?`}
                description="They will no longer teach this subject in this class. You can assign them again later."
                confirmLabel="Remove assignment"
                cancelLabel="Keep assignment"
                destructive
                onConfirm={() => inertiaAction('delete', `/classes/${schoolClass.id}/teacher-assignments/${pending!.id}`)}
            />
        </AppLayout>
    );
}
