import { DataTable, type Column } from '@/components/data-table/data-table';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { PersonAvatar } from '@/components/person-avatar';
import { PersonCell } from '@/components/person-cell';
import { ProgressRing } from '@/components/progress-ring';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { StudentSubjectsCard, type SubjectsCard } from '@/components/student-subjects-card';
import { GuardiansTab } from '@/components/students/guardians-tab';
import { LeaveTab } from '@/components/students/leave-tab';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useUrlTab } from '@/hooks/use-url-tab';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { ENROLLMENT_LABEL, ENROLLMENT_VARIANT } from '@/lib/labels';
import { type BreadcrumbItem, type Enrollment, type GuardianMatch, type Student } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CalendarDays, GraduationCap, Hash, Home, Layers, Pencil, Users } from 'lucide-react';
import { type ReactNode } from 'react';

/** This term's attendance for the ring; null when the viewer may not see it or no term runs today. */
interface AttendanceCard {
    term: string;
    total: number;
    present: number;
    late: number;
    absent: number;
    excused: number;
    rate: number | null;
}

/** The newest released results for leaders who may see them (subject, mark, grade only); null otherwise. */
interface ResultsCard {
    term: string;
    rows: { subject: string; mark: number | string | null; grade: string | null }[];
}

interface Props {
    student: Student;
    canEdit: boolean;
    canSubmitLeave: boolean;
    canManageGuardians: boolean;
    canReviewLeave: boolean;
    subjectsCard: SubjectsCard | null;
    attendanceCard: AttendanceCard | null;
    resultsCard: ResultsCard | null;
    guardianMatch?: GuardianMatch | null;
}

const TABS = ['overview', 'class', 'guardians', 'leave'] as const;

const ENROLLMENT_COLUMNS: Column<Enrollment>[] = [
    { id: 'year', header: 'Year', cell: (e) => e.academic_year?.year_label ?? '—' },
    { id: 'class', header: 'Class', cell: (e) => e.school_class?.display_name ?? '—' },
    { id: 'status', header: 'Status', cell: (e) => <StatusPill variant={ENROLLMENT_VARIANT[e.status]}>{ENROLLMENT_LABEL[e.status]}</StatusPill> },
    { id: 'from', header: 'From', cell: (e) => formatDate(e.starts_on) },
    { id: 'to', header: 'To', cell: (e) => formatDate(e.ends_on) },
];

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-muted-foreground text-sm">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

export default function StudentShow({
    student,
    canEdit,
    canSubmitLeave,
    canManageGuardians,
    canReviewLeave,
    subjectsCard,
    attendanceCard,
    resultsCard,
    guardianMatch,
}: Props) {
    const [tab, setTab] = useUrlTab(TABS, 'overview');
    const fullName = `${student.first_name} ${student.last_name}`;
    const listName = `${student.last_name}, ${student.first_name}`;
    const className =
        student.active_enrollment?.school_class?.display_name ?? student.enrollments?.find((e) => e.status === 'active')?.school_class?.display_name;
    /** Whole years since the date of birth, read from the ISO date parts (never parsed as free text). */
    const age = (() => {
        const [y, m, d] = student.date_of_birth.slice(0, 10).split('-').map(Number);
        if (!y || !m || !d) return null;
        const now = new Date();
        const years = now.getFullYear() - y - (now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d) ? 1 : 0);
        return years >= 0 ? years : null;
    })();
    const primaryGuardian = student.guardians?.find((g) => g.pivot?.is_primary) ?? student.guardians?.[0];
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Students', href: '/students' },
        { title: listName, href: `/students/${student.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={listName} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Student profile"
                    action={
                        canEdit && (
                            <Button asChild className="max-md:h-11">
                                <Link href={`/students/${student.id}/edit`}>
                                    <Pencil aria-hidden /> Edit student
                                </Link>
                            </Button>
                        )
                    }
                />

                <Card className="mb-6">
                    <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                        <PersonAvatar name={fullName} photo={{ kind: 'student', id: student.id, has: !!student.photo_path }} size="xl" />
                        <div className="min-w-0 flex-1 space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-2xl font-bold tracking-tight">{fullName}</h2>
                                {student.status === 'active' ? (
                                    <StatusPill variant="active">Active</StatusPill>
                                ) : (
                                    <StatusPill variant="inactive">Left</StatusPill>
                                )}
                            </div>
                            {student.preferred_name && <p className="text-muted-foreground text-sm">Known as {student.preferred_name}</p>}
                            <ul className="text-muted-foreground flex flex-wrap gap-x-5 gap-y-1 text-sm">
                                <li className="flex items-center gap-1.5">
                                    <Hash className="size-4" aria-hidden /> Admission{' '}
                                    <span className="text-foreground font-mono">{student.admission_number}</span>
                                </li>
                                {className && (
                                    <li className="flex items-center gap-1.5">
                                        <GraduationCap className="size-4" aria-hidden /> Class <span className="text-foreground">{className}</span>
                                    </li>
                                )}
                                {student.house && (
                                    <li className="flex items-center gap-1.5">
                                        <Home className="size-4" aria-hidden /> House <span className="text-foreground">{student.house}</span>
                                    </li>
                                )}
                                <li className="flex items-center gap-1.5">
                                    <CalendarDays className="size-4" aria-hidden /> Born{' '}
                                    <span className="text-foreground">{formatDate(student.date_of_birth)}</span>
                                </li>
                            </ul>
                            {primaryGuardian && (
                                <p className="text-muted-foreground text-sm">
                                    {primaryGuardian.pivot?.relation ?? 'Guardian'}: {primaryGuardian.full_name}
                                    {primaryGuardian.phone && <> · {primaryGuardian.phone}</>}
                                </p>
                            )}
                        </div>
                        {attendanceCard && (
                            <div className="flex items-center gap-4 sm:pl-4">
                                {attendanceCard.rate === null ? (
                                    <div className="text-center">
                                        <p className="text-muted-foreground text-2xl font-bold">—</p>
                                        <p className="text-muted-foreground text-xs">Attendance, {attendanceCard.term}</p>
                                        <p className="text-muted-foreground text-xs">Nothing recorded yet</p>
                                    </div>
                                ) : (
                                    <>
                                        <ProgressRing value={attendanceCard.rate} label={`Attendance, ${attendanceCard.term}`} />
                                        <ul className="text-muted-foreground text-xs">
                                            <li>{attendanceCard.present + attendanceCard.late} present or late</li>
                                            <li>{attendanceCard.absent} absent</li>
                                            <li>{attendanceCard.excused} excused</li>
                                            <li>{attendanceCard.total} days recorded</li>
                                        </ul>
                                    </>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Age" value={age ?? '—'} icon={CalendarDays} tone="brand" hint="From date of birth" />
                    <StatCard label="Guardians" value={student.guardians?.length ?? 0} icon={Users} tone="success" hint="Linked to this student" />
                    <StatCard
                        label="Subjects"
                        value={subjectsCard ? (subjectsCard.mode === 'elected' ? subjectsCard.subjects.length : 'All') : '—'}
                        icon={BookOpen}
                        tone="info"
                        hint={
                            subjectsCard
                                ? subjectsCard.mode === 'elected'
                                    ? 'Elected this year'
                                    : `All of ${subjectsCard.class}`
                                : 'No current class'
                        }
                    />
                    <StatCard label="Enrolments" value={student.enrollments?.length ?? 0} icon={Layers} tone="warning" hint="Years at the school" />
                </div>

                <Tabs activationMode="manual" value={tab} onValueChange={(v) => setTab(v as (typeof TABS)[number])}>
                    <div className="overflow-x-auto">
                        <TabsList className="h-auto w-max">
                            <TabsTrigger value="overview" className="min-h-11 px-4">
                                Overview
                            </TabsTrigger>
                            <TabsTrigger value="class" className="min-h-11 px-4">
                                Class and subjects
                            </TabsTrigger>
                            <TabsTrigger value="guardians" className="min-h-11 px-4">
                                Guardians
                            </TabsTrigger>
                            <TabsTrigger value="leave" className="min-h-11 px-4">
                                Withdrawal
                            </TabsTrigger>
                        </TabsList>
                    </div>

                    <TabsContent value="overview" className="mt-4 space-y-6">
                        {resultsCard && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Latest released results</CardTitle>
                                    <p className="text-muted-foreground text-sm">
                                        {resultsCard.term}. Subject, mark and grade as released; no overall figure.
                                    </p>
                                </CardHeader>
                                <CardContent>
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Subject</TableHead>
                                                <TableHead className="text-right">Mark</TableHead>
                                                <TableHead>Grade</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {resultsCard.rows.map((row) => (
                                                <TableRow key={row.subject}>
                                                    <TableCell>{row.subject}</TableCell>
                                                    <TableCell className="text-right tabular-nums">{row.mark ?? '—'}</TableCell>
                                                    <TableCell>{row.grade ?? '—'}</TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Personal details</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <Detail label="Admission number">
                                        <span className="font-mono">{student.admission_number}</span>
                                    </Detail>
                                    <Detail label="Date of birth">{formatDate(student.date_of_birth)}</Detail>
                                    <Detail label="Gender">{student.gender === 'M' ? 'Male' : 'Female'}</Detail>
                                    <Detail label="Nationality">{student.nationality}</Detail>
                                    {student.house && <Detail label="House">{student.house}</Detail>}
                                    {className && <Detail label="Class">{className}</Detail>}
                                    {student.left_at && <Detail label="Left on">{formatDate(student.left_at)}</Detail>}
                                    {student.left_reason && <Detail label="Reason for leaving">{student.left_reason}</Detail>}
                                </dl>
                                {canEdit && (
                                    <Button asChild variant="link" className="mt-4 inline-flex h-auto min-h-11 items-center p-0">
                                        <Link href={`/students/${student.id}/photo`}>View photo</Link>
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Siblings</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {student.siblings && student.siblings.length > 0 ? (
                                    <ul className="divide-y">
                                        {student.siblings.map((s) => (
                                            <li key={s.id}>
                                                <Link
                                                    href={`/students/${s.id}`}
                                                    className="hover:bg-muted/60 focus-visible:ring-ring flex min-h-11 items-center rounded-md px-2 py-2 focus-visible:ring-2 focus-visible:outline-hidden"
                                                >
                                                    <PersonCell
                                                        name={`${s.first_name} ${s.last_name}`}
                                                        secondary={s.active_enrollment?.school_class?.display_name}
                                                        photo={{ kind: 'student', id: s.id, has: !!s.photo_path }}
                                                    />
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <EmptyState
                                        icon={Users}
                                        title="No siblings on record"
                                        description="Students who share a guardian with this student appear here."
                                    />
                                )}
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="class" className="mt-4 space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Enrolment history</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <DataTable
                                    caption="Enrolment history"
                                    columns={ENROLLMENT_COLUMNS}
                                    rows={student.enrollments ?? []}
                                    getRowKey={(e) => e.id}
                                    mobileCard={(e) => (
                                        <div className="space-y-1 text-sm">
                                            <div className="flex items-center justify-between gap-2">
                                                <p className="font-medium">{e.school_class?.display_name ?? '—'}</p>
                                                <StatusPill variant={ENROLLMENT_VARIANT[e.status]}>{ENROLLMENT_LABEL[e.status]}</StatusPill>
                                            </div>
                                            <p className="text-muted-foreground">
                                                {e.academic_year?.year_label ?? '—'} · {formatDate(e.starts_on)} to {formatDate(e.ends_on)}
                                            </p>
                                        </div>
                                    )}
                                    empty={{ title: 'No enrolments yet', description: 'None yet.' }}
                                />
                            </CardContent>
                        </Card>
                        {subjectsCard && <StudentSubjectsCard card={subjectsCard} />}
                    </TabsContent>

                    <TabsContent value="guardians" className="mt-4">
                        <GuardiansTab
                            student={student}
                            canManageGuardians={canManageGuardians}
                            guardianMatch={guardianMatch}
                            onSaved={() => setTab('guardians', true)}
                        />
                    </TabsContent>

                    <TabsContent value="leave" className="mt-4">
                        <LeaveTab
                            student={student}
                            canSubmitLeave={canSubmitLeave}
                            canReviewLeave={canReviewLeave}
                            onSaved={() => setTab('leave', true)}
                        />
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}
