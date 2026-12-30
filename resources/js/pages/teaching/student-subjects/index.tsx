import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { FilterBar } from '@/components/filter-bar';
import InputError from '@/components/input-error';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { StatCard } from '@/components/stat-card';
import { AssignDialog } from '@/components/teaching/assign-dialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { MultiSelect } from '@/components/ui/multi-select';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { inertiaAction } from '@/lib/inertia-action';
import { enrolmentKpis } from '@/lib/teaching-kpis';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass, type Student, type StudentSubject, type Subject } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpen, BookPlus, GraduationCap } from 'lucide-react';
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

type AssignmentRow = StudentSubject & { student: Student; subject: Subject };

interface Props {
    schoolClass: ClassWithSection;
    students: StudentOption[];
    optionalSubjects: SubjectOption[];
    assignments: AssignmentRow[];
    academicYears: AcademicYear[];
    filters: { academic_year_id: string | number | null };
    canAssign: boolean;
}

export default function StudentSubjectsIndex({ schoolClass, students, optionalSubjects, assignments, academicYears, filters, canAssign }: Props) {
    const path = `/classes/${schoolClass.id}/student-subjects`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Optional Subjects', href: '/student-subjects' },
        { title: schoolClass.display_name, href: path },
    ];

    const yearId = filters.academic_year_id ? String(filters.academic_year_id) : null;
    const { busy, visit } = useTableQuery(path, { academic_year_id: yearId });
    const clear = () => visit({ academic_year_id: undefined });
    const [pending, setPending] = useState<AssignmentRow | null>(null);
    const [assignOpen, setAssignOpen] = useState(false);
    const kpis = enrolmentKpis(assignments);

    const { data, setData, post, errors, processing, reset } = useForm({
        student_id: '',
        subject_ids: [] as number[],
        academic_year_id: yearId ?? '',
    });
    // The server answers on subject_id (none chosen) or subject_ids (too many, or a bad id).
    const formErrors = errors as Record<string, string | undefined>;
    const takenIds = new Set(
        assignments
            .filter(
                (a) => String(a.student_id) === data.student_id && (!data.academic_year_id || String(a.academic_year_id) === data.academic_year_id),
            )
            .map((a) => a.subject_id),
    );
    const subjectOptions = optionalSubjects.map((s) => ({
        id: s.id,
        label: s.code ? `${s.name} (${s.code})` : s.name,
        locked: takenIds.has(s.id),
        note: takenIds.has(s.id) ? 'Already enrolled' : undefined,
    }));

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(path, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setAssignOpen(false);
            },
        });
    }

    const studentName = (s?: Student) => (s ? `${s.last_name}, ${s.first_name}` : '—');

    const columns: Column<AssignmentRow>[] = [
        {
            id: 'student',
            header: 'Student',
            cell: (ss) => (
                <PersonCell
                    name={studentName(ss.student)}
                    photo={ss.student ? { kind: 'student', id: ss.student.id, has: !!ss.student.photo_path } : undefined}
                />
            ),
        },
        { id: 'subject', header: 'Subject', cell: (ss) => ss.subject?.name ?? '—' },
        { id: 'assigned', header: 'Enrolled on', cell: (ss) => formatDate(ss.assigned_at) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Optional subjects — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={`Optional subjects: ${schoolClass.display_name}`}
                    description={`${schoolClass.year_group.section.name}. Which optional subjects each student takes.`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            {canAssign && (
                                <AssignDialog
                                    label="Enrol student"
                                    description="The student takes the subject for the academic year you choose."
                                    icon={BookPlus}
                                    open={assignOpen}
                                    onOpenChange={setAssignOpen}
                                >
                                    <form onSubmit={submit} className="space-y-4">
                                        <ActionError errorKey="assignment" title="Could not change the enrolment" />
                                        <div className="space-y-1">
                                            <Label htmlFor="ss_student_id">Student</Label>
                                            <Select value={data.student_id} onValueChange={(v) => setData('student_id', v)}>
                                                <SelectTrigger id="ss_student_id" className="max-md:h-11">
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
                                            <Label htmlFor="ss_subject_id">Subjects</Label>
                                            <MultiSelect
                                                id="ss_subject_id"
                                                label="Subjects"
                                                options={subjectOptions}
                                                value={data.subject_ids}
                                                onChange={(ids) => setData('subject_ids', ids)}
                                                placeholder="Select subjects"
                                                searchPlaceholder="Search subjects"
                                                invalid={!!formErrors.subject_id || !!formErrors.subject_ids}
                                            />
                                            <InputError message={formErrors.subject_id ?? formErrors.subject_ids} />
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="ss_year_id">Academic year</Label>
                                            <Select value={data.academic_year_id} onValueChange={(v) => setData('academic_year_id', v)}>
                                                <SelectTrigger id="ss_year_id" className="max-md:h-11">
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

                                        <Button
                                            type="submit"
                                            loading={processing}
                                            loadingText="Enrolling…"
                                            disabled={data.subject_ids.length === 0}
                                            className="max-md:h-11"
                                        >
                                            Enrol student
                                        </Button>
                                    </form>
                                </AssignDialog>
                            )}
                            <Button variant="outline" asChild className="max-md:h-11">
                                <Link href="/student-subjects">
                                    <ArrowLeft aria-hidden /> All classes
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {!assignOpen && <ActionError errorKey="assignment" title="Could not change the enrolment" />}

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Enrolments"
                        value={kpis.enrolments}
                        icon={BookPlus}
                        tone="brand"
                        hint={yearId ? 'In the chosen year' : 'In the current year'}
                    />
                    <StatCard label="Students" value={kpis.students} icon={GraduationCap} tone="info" hint="With an optional subject" />
                    <StatCard label="Subjects" value={kpis.subjects} icon={BookOpen} tone="success" hint="Chosen in this class" />
                </div>

                <ListCard
                    toolbar={
                        <FilterBar className="mb-0" hasActiveFilters={!!yearId} onClear={clear} count={assignments.length} noun="enrolment">
                            <Select value={yearId ?? 'current'} onValueChange={(v) => visit({ academic_year_id: v === 'current' ? undefined : v })}>
                                <SelectTrigger className="w-full sm:w-56" aria-label="Filter by academic year">
                                    <SelectValue placeholder="Current year" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="current">Current year</SelectItem>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.year_label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FilterBar>
                    }
                >
                    <DataTable
                        flush
                        caption={`Optional subject enrolments, ${schoolClass.display_name}`}
                        columns={columns}
                        rows={assignments}
                        getRowKey={(ss) => ss.id}
                        busy={busy}
                        actions={
                            canAssign
                                ? (ss) => (
                                      <RowActions
                                          label={`${studentName(ss.student)}, ${ss.subject?.name ?? 'subject'}`}
                                          actions={[{ label: 'Remove', destructive: true, onSelect: () => setPending(ss) }]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(ss) => (
                            <div className="space-y-2">
                                <PersonCell
                                    name={studentName(ss.student)}
                                    secondary={ss.subject?.name}
                                    photo={ss.student ? { kind: 'student', id: ss.student.id, has: !!ss.student.photo_path } : undefined}
                                />
                                <p className="text-muted-foreground text-sm">Enrolled on {formatDate(ss.assigned_at)}</p>
                            </div>
                        )}
                        empty={
                            yearId
                                ? {
                                      title: 'No enrolments in this year',
                                      description: 'Try another year or go back to the current year.',
                                      onClearFilters: clear,
                                  }
                                : {
                                      title: 'No optional subject enrolments yet',
                                      description: canAssign
                                          ? 'Use the Enrol button above to add a student to an optional subject.'
                                          : 'No student in this class has an optional subject this year.',
                                  }
                        }
                    />
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Remove ${pending?.subject?.name ?? 'this subject'} for ${pending?.student?.first_name ?? 'this student'}?`}
                description="The student will no longer take this subject this year. You can add it again later."
                confirmLabel="Remove subject"
                cancelLabel="Keep subject"
                destructive
                onConfirm={() => inertiaAction('delete', `${path}/${pending!.id}`)}
            />
        </AppLayout>
    );
}
