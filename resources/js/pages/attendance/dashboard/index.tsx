import { StudentHistorySheet } from '@/components/attendance/student-history-sheet';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { canGoForward, dashboardUrl, formatPct, shiftDate } from '@/lib/attendance-dashboard';
import { formatDate, formatTime } from '@/lib/dates';
import { type BreadcrumbItem } from '@/types';
import { type DashboardAlerts, type DashboardPageProps, type DashboardView, type Snapshot, type SnapshotRow } from '@/types/attendance';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { CalendarOff, ChevronLeft, ChevronRight, CircleCheck, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Attendance dashboard', href: '/attendance/dashboard' }];
const VIEWS: { value: DashboardView; label: string }[] = [
    { value: 'day', label: 'Day' },
    { value: 'week', label: 'Week' },
    { value: 'month', label: 'Month' },
];
const COLUMNS = ['Class', 'Students', 'Present', 'Absent', 'Late', 'Excused', 'Not recorded', '% present', 'Recorded by', 'Updated'];
const RANGE_COLUMNS = ['Day', 'Students', 'Present', 'Absent', 'Late', 'Excused', 'Not recorded', '% present'];

export default function AttendanceDashboard({ view, date, today, period, snapshot, alerts }: DashboardPageProps) {
    const [busy, setBusy] = useState(false);
    const [history, setHistory] = useState<{ id: number; name: string } | null>(null);

    function go(nextView: DashboardView, nextDate: string) {
        router.get(
            dashboardUrl(nextView, nextDate),
            {},
            {
                only: ['view', 'date', 'today', 'period', 'snapshot'],
                preserveState: true,
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Attendance dashboard" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Attendance dashboard" description="Every class you may see, by day, week or month." />

                <div className="mb-4 flex flex-col gap-3 md:flex-row md:items-center">
                    <Tabs value={view} onValueChange={(v) => go(v as DashboardView, date)}>
                        <TabsList aria-label="Period">
                            {VIEWS.map((v) => (
                                <TabsTrigger key={v.value} value={v.value} className="min-h-11 px-4 md:min-h-8">
                                    {v.label}
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    <div className="flex items-center gap-2 md:ml-auto" role="group" aria-label="Change period">
                        <Button
                            variant="outline"
                            className="size-11 md:size-9"
                            aria-label={`Previous ${view}`}
                            onClick={() => go(view, shiftDate(view, date, -1))}
                        >
                            <ChevronLeft className="size-4" aria-hidden />
                        </Button>
                        <p className="min-w-0 flex-1 text-center text-sm font-medium md:min-w-56" aria-live="polite">
                            {period.label}
                        </p>
                        <Button
                            variant="outline"
                            className="size-11 md:size-9"
                            aria-label={`Next ${view}`}
                            disabled={!canGoForward(view, date, today)}
                            onClick={() => go(view, shiftDate(view, date, 1))}
                        >
                            <ChevronRight className="size-4" aria-hidden />
                        </Button>
                        <Button variant="outline" className="max-md:h-11" disabled={date === today} onClick={() => go(view, today)}>
                            Today
                        </Button>
                    </div>
                </div>

                <section aria-labelledby="alerts-heading" className="mb-6">
                    <h2 id="alerts-heading" className="sr-only">
                        Alerts
                    </h2>
                    <Deferred data="alerts" fallback={<AlertsSkeleton />}>
                        {alerts ? <Alerts alerts={alerts} onHistory={(s) => setHistory(s)} /> : <AlertsSkeleton />}
                    </Deferred>
                </section>

                <section aria-labelledby="snapshot-heading" aria-busy={busy}>
                    <h2 id="snapshot-heading" className="mb-3 text-lg font-semibold">
                        {view === 'day' ? 'All classes' : 'School days'}
                    </h2>
                    <Deferred
                        data="snapshot"
                        fallback={<TableSkeleton columns={view === 'day' ? COLUMNS : RANGE_COLUMNS} label="Loading attendance" />}
                    >
                        {snapshot ? (
                            <div className={busy ? 'opacity-60 transition-opacity motion-reduce:transition-none' : ''}>
                                {busy && (
                                    <p role="status" className="sr-only">
                                        Loading attendance
                                    </p>
                                )}
                                <SnapshotView snapshot={snapshot} view={view} onOpenDay={(d) => go('day', d)} date={date} />
                            </div>
                        ) : (
                            <TableSkeleton columns={view === 'day' ? COLUMNS : RANGE_COLUMNS} label="Loading attendance" />
                        )}
                    </Deferred>
                </section>
            </div>
            <StudentHistorySheet student={history} onClose={() => setHistory(null)} />
        </AppLayout>
    );
}

function AlertsSkeleton() {
    return (
        <div aria-busy="true">
            <p role="status" className="sr-only">
                Loading alerts
            </p>
            <div aria-hidden className="grid gap-4 md:grid-cols-2">
                <Skeleton className="h-36 motion-reduce:animate-none" />
                <Skeleton className="h-36 motion-reduce:animate-none" />
            </div>
        </div>
    );
}

function Alerts({ alerts, onHistory }: { alerts: DashboardAlerts; onHistory: (s: { id: number; name: string }) => void }) {
    const { unrecorded, absences } = alerts;
    const absenceDays = absences.days.length;

    return (
        <div className="grid gap-4 md:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        {unrecorded.total > 0 ? (
                            <TriangleAlert className="text-warning size-4" aria-hidden />
                        ) : (
                            <CircleCheck className="text-success size-4" aria-hidden />
                        )}
                        Unrecorded classes: {unrecorded.total}
                    </CardTitle>
                    <CardDescription>Classes with students and no attendance on a school day. Today counts after 10:00.</CardDescription>
                </CardHeader>
                <CardContent>
                    {unrecorded.total === 0 ? (
                        <p className="text-muted-foreground text-sm">Every class has attendance for the school days so far.</p>
                    ) : (
                        <ul className="bg-card divide-y rounded-xl border">
                            {unrecorded.classes.map((c) => (
                                <li key={c.class_id} className="flex items-center justify-between gap-3 p-3">
                                    <div className="min-w-0">
                                        <p className="font-medium">{c.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {c.includes_today ? 'Today' : `Latest ${formatDate(c.latest[0])}`} · {c.days} school{' '}
                                            {c.days === 1 ? 'day' : 'days'} without attendance
                                        </p>
                                    </div>
                                    <Button asChild variant="outline" size="sm" className="max-md:h-11">
                                        <Link href={`/attendance/register?class_id=${c.class_id}&date=${c.latest[0]}`}>Open register</Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {unrecorded.total > unrecorded.classes.length && (
                        <p className="text-muted-foreground mt-2 text-xs">
                            Showing {unrecorded.classes.length} of {unrecorded.total} classes.
                        </p>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2 text-base">
                        {absences.total > 0 ? (
                            <TriangleAlert className="text-warning size-4" aria-hidden />
                        ) : (
                            <CircleCheck className="text-success size-4" aria-hidden />
                        )}
                        Absent {absenceDays || 3} school days in a row: {absences.total}
                    </CardTitle>
                    <CardDescription>
                        {absenceDays > 0
                            ? `Marked absent on ${absences.days.map((d) => formatDate(d)).join(', ')}.`
                            : 'There are not enough school days yet.'}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {absences.total === 0 ? (
                        <p className="text-muted-foreground text-sm">No student has been absent every one of these days.</p>
                    ) : (
                        <ul className="bg-card divide-y rounded-xl border">
                            {absences.students.map((s) => (
                                <li key={s.student_id} className="flex items-center justify-between gap-3 p-3">
                                    <div className="min-w-0">
                                        <p className="font-medium">{s.name}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {s.class_name} · {s.admission_number}
                                        </p>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="max-md:h-11"
                                        onClick={() => onHistory({ id: s.student_id, name: s.name })}
                                    >
                                        History
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {absences.total > absences.students.length && (
                        <p className="text-muted-foreground mt-2 text-xs">
                            Showing {absences.students.length} of {absences.total} students.
                        </p>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

function NotRecorded({ n }: { n: number }) {
    return n > 0 ? (
        <span className="text-warning inline-flex items-center gap-1 font-medium">
            <TriangleAlert className="size-3.5" aria-hidden />
            {n}
            <span className="sr-only"> not recorded</span>
        </span>
    ) : (
        <span>0</span>
    );
}

function SnapshotView({
    snapshot,
    view,
    date,
    onOpenDay,
}: {
    snapshot: Snapshot;
    view: DashboardView;
    date: string;
    onOpenDay: (date: string) => void;
}) {
    if (snapshot.state !== 'ready') {
        return (
            <EmptyState title="No register this day" description={snapshot.message ?? 'There is no attendance for this day.'} icon={CalendarOff} />
        );
    }
    if (snapshot.rows.length === 0) {
        return (
            <EmptyState
                title={view === 'day' ? 'No classes to show' : 'No school days in this period'}
                description={
                    view === 'day'
                        ? 'Class staff, heads, deputies and reception see classes here. If you expected some, ask an administrator.'
                        : 'There is no school day in this period yet, or you have no classes to see.'
                }
                icon={CalendarOff}
            />
        );
    }
    const t = snapshot.totals;
    const range = view !== 'day';

    return (
        <>
            <div className="mb-4 grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Present"
                    value={formatPct(t.pct_present)}
                    hint={range ? 'Present of students on the roll, all school days listed.' : `${t.present} of ${t.students} students present.`}
                />
                <StatCard label="Absent or late" value={t.absent + t.late} hint={`${t.absent} absent, ${t.late} late, ${t.excused} excused.`} />
                <StatCard
                    label="Not recorded"
                    value={t.not_recorded}
                    hint={t.not_recorded === 0 ? 'Everything is recorded.' : 'Students with no attendance yet.'}
                />
            </div>

            <div className="bg-card hidden rounded-xl border md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {(range ? RANGE_COLUMNS : COLUMNS).map((c, i) => (
                                <TableHead key={c} className={i > 0 && i < 8 ? 'text-right' : ''}>
                                    {c}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {snapshot.rows.map((r) => (
                            <TableRow key={r.date ?? r.class_id}>
                                <TableCell className="font-medium">
                                    {range ? (
                                        <Button variant="link" className="h-auto p-0" onClick={() => onOpenDay(r.date as string)}>
                                            {formatDate(r.date)}
                                        </Button>
                                    ) : (
                                        <>
                                            <Link href={`/attendance/register?class_id=${r.class_id}&date=${date}`} className="hover:underline">
                                                {r.name}
                                            </Link>
                                            <p className="text-muted-foreground text-xs font-normal">{r.section}</p>
                                        </>
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">{r.students}</TableCell>
                                <TableCell className="text-right tabular-nums">{r.present}</TableCell>
                                <TableCell className="text-right tabular-nums">{r.absent}</TableCell>
                                <TableCell className="text-right tabular-nums">{r.late}</TableCell>
                                <TableCell className="text-right tabular-nums">{r.excused}</TableCell>
                                <TableCell className="text-right tabular-nums">
                                    <NotRecorded n={r.students > 0 ? r.not_recorded : 0} />
                                </TableCell>
                                <TableCell className="text-right tabular-nums">{formatPct(r.pct_present)}</TableCell>
                                {!range && (
                                    <TableCell className="text-sm">
                                        {r.recorded_by ?? <span className="text-muted-foreground">Not recorded</span>}
                                    </TableCell>
                                )}
                                {!range && <TableCell className="text-sm tabular-nums">{formatTime(r.updated_at)}</TableCell>}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="space-y-3 md:hidden" aria-label={range ? 'School days' : 'Classes'}>
                {snapshot.rows.map((r) => (
                    <MobileCard key={r.date ?? r.class_id} r={r} range={range} date={date} onOpenDay={onOpenDay} />
                ))}
            </ul>
        </>
    );
}

function MobileCard({ r, range, date, onOpenDay }: { r: SnapshotRow; range: boolean; date: string; onOpenDay: (date: string) => void }) {
    return (
        <li className="bg-card rounded-xl border p-3">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    {range ? (
                        <Button variant="link" className="h-11 p-0 text-base font-medium" onClick={() => onOpenDay(r.date as string)}>
                            {formatDate(r.date)}
                        </Button>
                    ) : (
                        <Link
                            href={`/attendance/register?class_id=${r.class_id}&date=${date}`}
                            className="inline-flex min-h-11 items-center font-medium hover:underline"
                        >
                            {r.name}
                        </Link>
                    )}
                    {!range && <p className="text-muted-foreground text-xs">{r.section}</p>}
                </div>
                <p className="text-right">
                    <span className="text-xl font-semibold tabular-nums">{formatPct(r.pct_present)}</span>
                    <span className="text-muted-foreground block text-xs">present</span>
                </p>
            </div>
            <dl className="mt-2 grid grid-cols-3 gap-2 text-center text-sm">
                {(
                    [
                        ['Students', r.students],
                        ['Present', r.present],
                        ['Absent', r.absent],
                        ['Late', r.late],
                        ['Excused', r.excused],
                    ] as const
                ).map(([label, n]) => (
                    <div key={label} className="rounded-md border p-1.5">
                        <dt className="text-muted-foreground text-xs">{label}</dt>
                        <dd className="font-medium tabular-nums">{n}</dd>
                    </div>
                ))}
                <div className="rounded-md border p-1.5">
                    <dt className="text-muted-foreground text-xs">Not recorded</dt>
                    <dd className="font-medium tabular-nums">
                        <NotRecorded n={r.students > 0 ? r.not_recorded : 0} />
                    </dd>
                </div>
            </dl>
            {!range && (
                <p className="text-muted-foreground mt-2 text-xs">
                    {r.recorded_by ? `Recorded by ${r.recorded_by} at ${formatTime(r.updated_at)}` : 'Not recorded'}
                </p>
            )}
        </li>
    );
}
