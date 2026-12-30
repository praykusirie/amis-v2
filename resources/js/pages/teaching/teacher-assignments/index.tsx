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
import { inertiaAction } from '@/lib/inertia-action';
import { assignmentKpis } from '@/lib/teaching-kpis';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass, type Subject, type TeacherAssignment, type User } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpen, ClipboardList, UserPlus, Users } from 'lucide-react';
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
    year_group: { id: number; name: string; section_id: number; section: { name: string } };
}

type AssignmentRow = TeacherAssignment & { user: User; subject: Subject; academic_year: AcademicYear };

interface Props {
    schoolClass: ClassWithSection;
    assignments: AssignmentRow[];
    teachers: TeacherOption[];
    subjects: SubjectOption[];
    academicYears: AcademicYear[];
    filters: { academic_year_id: string | null };
    canManage: boolean;
}

export default function TeacherAssignmentsIndex({ schoolClass, assignments, teachers, subjects, academicYears, filters, canManage }: Props) {
    const path = `/classes/${schoolClass.id}/teacher-assignments`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Teacher Assignments', href: '/teacher-assignments' },
        { title: schoolClass.display_name, href: path },
    ];

    const { busy, visit } = useTableQuery(path, { academic_year_id: filters.academic_year_id });
    const clear = () => visit({ academic_year_id: undefined });
    const [pending, setPending] = useState<AssignmentRow | null>(null);
    const [assignOpen, setAssignOpen] = useState(false);
    const kpis = assignmentKpis(assignments);

    const { data, setData, post, errors, processing, reset, transform } = useForm({
        user_id: '',
        subject_ids: [] as number[],
        academic_year_id: filters.academic_year_id ?? '',
    });
    const formErrors = errors as Record<string, string | undefined>;
    const classSubjects = subjects
        .filter((s) => s.section_id === schoolClass.year_group.section_id)
        .map((s) => ({ id: s.id, label: s.code ? `${s.name} (${s.code})` : s.name }));

    function submit(e: React.FormEvent) {
        e.preventDefault();
        transform((d) => ({
            user_id: d.user_id,
            academic_year_id: d.academic_year_id,
            pairs: d.subject_ids.map((subjectId) => ({ class_id: schoolClass.id, subject_id: subjectId })),
        }));
        post('/teacher-assignments/bulk', {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setAssignOpen(false);
            },
        });
    }

    const columns: Column<AssignmentRow>[] = [
        {
            id: 'teacher',
            header: 'Teacher',
            cell: (ta) => (
                <PersonCell
                    name={ta.user?.name ?? '—'}
                    secondary={ta.user?.email}
                    photo={ta.user ? { kind: 'staff', id: ta.user.id, has: !!ta.user.has_photo } : undefined}
                />
            ),
        },
        { id: 'subject', header: 'Subject', cell: (ta) => ta.subject?.name ?? '—' },
        { id: 'year', header: 'Year', cell: (ta) => ta.academic_year?.year_label ?? '—' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Teacher assignments — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={`Teacher assignments: ${schoolClass.display_name}`}
                    description={`${schoolClass.year_group.section.name}. Which teacher teaches which subject in this class.`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            {canManage && (
                                <AssignDialog
                                    label="Assign teacher"
                                    description="Choose who teaches which subject in this class, and for which academic year."
                                    icon={UserPlus}
                                    open={assignOpen}
                                    onOpenChange={setAssignOpen}
                                >
                                    <form onSubmit={submit} className="space-y-4">
                                        <ActionError errorKey="assignment" title="Could not change the assignment" />
                                        <div className="space-y-1">
                                            <Label htmlFor="ta_user_id">Teacher</Label>
                                            <Select value={data.user_id} onValueChange={(v) => setData('user_id', v)}>
                                                <SelectTrigger id="ta_user_id" className="max-md:h-11">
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
                                            <Label htmlFor="ta_subject_id">Subjects</Label>
                                            <MultiSelect
                                                id="ta_subject_id"
                                                label="Subjects"
                                                options={classSubjects}
                                                value={data.subject_ids}
                                                onChange={(ids) => setData('subject_ids', ids)}
                                                placeholder="Select subjects"
                                                searchPlaceholder="Search subjects"
                                                invalid={!!formErrors.pairs}
                                            />
                                            <InputError message={formErrors.pairs} />
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="ta_year_id">Academic year</Label>
                                            <Select value={data.academic_year_id} onValueChange={(v) => setData('academic_year_id', v)}>
                                                <SelectTrigger id="ta_year_id" className="max-md:h-11">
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

                                        <Button type="submit" disabled={processing || data.subject_ids.length === 0} className="max-md:h-11">
                                            {processing ? (
                                                'Assigning…'
                                            ) : (
                                                <>
                                                    <UserPlus aria-hidden /> Assign teacher
                                                </>
                                            )}
                                        </Button>
                                    </form>
                                </AssignDialog>
                            )}
                            <Button variant="outline" asChild className="max-md:h-11">
                                <Link href="/teacher-assignments">
                                    <ArrowLeft aria-hidden /> All classes
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {!assignOpen && <ActionError errorKey="assignment" title="Could not change the assignment" />}

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Assignments"
                        value={kpis.assignments}
                        icon={ClipboardList}
                        tone="brand"
                        hint={filters.academic_year_id ? 'In the chosen year' : 'In every year'}
                    />
                    <StatCard label="Teachers" value={kpis.teachers} icon={Users} tone="info" hint="With a subject in this class" />
                    <StatCard label="Subjects" value={kpis.subjects} icon={BookOpen} tone="success" hint="Taught in this class" />
                </div>

                <ListCard
                    toolbar={
                        <FilterBar
                            className="mb-0"
                            hasActiveFilters={!!filters.academic_year_id}
                            onClear={clear}
                            count={assignments.length}
                            noun="assignment"
                        >
                            <Select
                                value={filters.academic_year_id ?? 'all'}
                                onValueChange={(v) => visit({ academic_year_id: v === 'all' ? undefined : v })}
                            >
                                <SelectTrigger className="w-full sm:w-56" aria-label="Filter by academic year">
                                    <SelectValue placeholder="All years" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All years</SelectItem>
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
                        caption={`Teacher assignments, ${schoolClass.display_name}`}
                        columns={columns}
                        rows={assignments}
                        getRowKey={(ta) => ta.id}
                        busy={busy}
                        actions={
                            canManage
                                ? (ta) => (
                                      <RowActions
                                          label={`${ta.user?.name ?? 'teacher'}, ${ta.subject?.name ?? 'subject'}`}
                                          actions={[{ label: 'Remove', destructive: true, onSelect: () => setPending(ta) }]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(ta) => (
                            <div className="space-y-2">
                                <PersonCell
                                    name={ta.user?.name ?? '—'}
                                    secondary={ta.user?.email}
                                    photo={ta.user ? { kind: 'staff', id: ta.user.id, has: !!ta.user.has_photo } : undefined}
                                />
                                <p className="text-sm">
                                    {ta.subject?.name ?? '—'} <span className="text-muted-foreground">· {ta.academic_year?.year_label ?? '—'}</span>
                                </p>
                            </div>
                        )}
                        empty={
                            filters.academic_year_id
                                ? { title: 'No assignments in this year', description: 'Try another year or show all years.', onClearFilters: clear }
                                : {
                                      title: 'No teachers assigned yet',
                                      description: canManage
                                          ? 'Use the Assign button above to give a teacher a subject.'
                                          : 'No teacher is assigned to this class yet.',
                                  }
                        }
                    />
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Remove ${pending?.user?.name ?? 'this teacher'} from ${pending?.subject?.name ?? 'this subject'}?`}
                description="They will no longer teach this subject in this class. You can assign them again later."
                confirmLabel="Remove assignment"
                cancelLabel="Keep assignment"
                destructive
                onConfirm={() => inertiaAction('delete', `${path}/${pending!.id}`)}
            />
        </AppLayout>
    );
}
