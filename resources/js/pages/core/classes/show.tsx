import { EmptyState } from '@/components/empty-state';
import { IconTile } from '@/components/icon-tile';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, GraduationCap, Pencil, UserCheck, Users } from 'lucide-react';

interface Props {
    schoolClass: SchoolClass;
    academicYear: AcademicYear | null;
    staff: { id: number; user_id: number; name: string; role: 'homeroom' | 'assistant'; has_photo: boolean }[];
    subjects: { id: number; subject: string; teacher: string }[];
    stats: { students: number; staff: number | null; subjects: number | null };
    can: { manage: boolean; viewStudents: boolean; viewStaff: boolean; viewAssignments: boolean };
}

const ROLE_LABEL = { homeroom: 'Homeroom teacher', assistant: 'Assistant teacher' } as const;

/** One label and value in the class details card. */
function Detail({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="mt-1 text-sm font-medium">{children}</dd>
        </div>
    );
}

export default function ClassShow({ schoolClass, academicYear, staff, subjects, stats, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'School Setup', href: '/school-setup' },
        { title: 'Classes', href: '/classes' },
        { title: schoolClass.display_name, href: `/classes/${schoolClass.id}` },
    ];
    const yearLabel = academicYear?.year_label;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${schoolClass.display_name} details`} />
            <div className="p-4 md:p-6">
                <PageHeader
                    title={schoolClass.display_name}
                    description={yearLabel ? `Class details for ${yearLabel}` : 'No current academic year is set'}
                    action={
                        can.manage && (
                            <Button asChild>
                                <Link href={`/classes/${schoolClass.id}/edit`}>
                                    <Pencil aria-hidden /> Edit class
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <StatCard
                        label="Students"
                        value={stats.students}
                        icon={Users}
                        tone="brand"
                        hint={yearLabel ? `Enrolled in ${yearLabel}` : 'No current year'}
                    />
                    {stats.staff !== null && (
                        <StatCard label="Class staff" value={stats.staff} icon={UserCheck} tone="success" hint="Homeroom and assistants" />
                    )}
                    {stats.subjects !== null && (
                        <StatCard label="Subjects taught" value={stats.subjects} icon={BookOpen} tone="info" hint="With a teacher assigned" />
                    )}
                </div>

                <div className="mt-6 grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <div className="flex items-center gap-3">
                                <IconTile icon={GraduationCap} />
                                <div>
                                    <CardTitle className="text-base">Class details</CardTitle>
                                    <CardDescription>From the school structure</CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-2 gap-4">
                                <Detail label="Class">{schoolClass.display_name}</Detail>
                                <Detail label="Status">
                                    <StatusPill variant={schoolClass.is_active ? 'active' : 'inactive'}>
                                        {schoolClass.is_active ? 'Active' : 'Inactive'}
                                    </StatusPill>
                                </Detail>
                                <Detail label="Year group">{schoolClass.year_group?.name ?? '—'}</Detail>
                                <Detail label="Section">{schoolClass.year_group?.section?.name ?? '—'}</Detail>
                                <Detail label="Stream">{schoolClass.stream ?? '—'}</Detail>
                                <Detail label="Academic year">{yearLabel ?? '—'}</Detail>
                            </dl>
                            {can.viewStudents && (
                                <Button asChild variant="outline" className="mt-5 w-full">
                                    <Link href={`/students?class_id=${schoolClass.id}`}>
                                        <Users aria-hidden /> View students
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>

                    <div className="space-y-6 lg:col-span-2">
                        {can.viewStaff && (
                            <Card>
                                <CardHeader className="flex-row items-start justify-between gap-3">
                                    <div>
                                        <CardTitle className="text-base">Class staff</CardTitle>
                                        <CardDescription>Homeroom teacher and assistants</CardDescription>
                                    </div>
                                    {can.viewStaff && (
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={`/classes/${schoolClass.id}/staff`}>Manage staff</Link>
                                        </Button>
                                    )}
                                </CardHeader>
                                <CardContent>
                                    {staff.length === 0 ? (
                                        <EmptyState
                                            icon={UserCheck}
                                            title="No class staff yet"
                                            description="A homeroom teacher has not been assigned to this class."
                                        />
                                    ) : (
                                        <ul className="divide-y">
                                            {staff.map((s) => (
                                                <li key={s.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                                    <PersonCell
                                                        name={s.name}
                                                        secondary={ROLE_LABEL[s.role]}
                                                        photo={{ kind: 'staff', id: s.user_id, has: s.has_photo }}
                                                    />
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {can.viewAssignments && (
                            <Card>
                                <CardHeader className="flex-row items-start justify-between gap-3">
                                    <div>
                                        <CardTitle className="text-base">Subjects and teachers</CardTitle>
                                        <CardDescription>
                                            {yearLabel ? `Assignments for ${yearLabel}` : 'Needs a current academic year'}
                                        </CardDescription>
                                    </div>
                                    {can.viewAssignments && (
                                        <Button asChild variant="outline" size="sm">
                                            <Link href={`/classes/${schoolClass.id}/teacher-assignments`}>Manage teachers</Link>
                                        </Button>
                                    )}
                                </CardHeader>
                                <CardContent>
                                    {subjects.length === 0 ? (
                                        <EmptyState
                                            icon={BookOpen}
                                            title="No subject teachers yet"
                                            description="Assign a teacher to each subject taught in this class."
                                        />
                                    ) : (
                                        <ul className="divide-y">
                                            {subjects.map((s) => (
                                                <li key={s.id} className="flex items-center justify-between gap-3 py-3 text-sm first:pt-0 last:pb-0">
                                                    <span className="font-medium">{s.subject}</span>
                                                    <span className="text-muted-foreground">{s.teacher}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
