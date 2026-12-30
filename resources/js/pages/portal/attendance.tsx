import { EmptyState } from '@/components/empty-state';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalAttendanceDay, type PortalAttendanceSummary, type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head, Link } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';

interface Props {
    child: PortalChild;
    switcher: PortalSwitcherChild[];
    terms: { id: number; label: string }[];
    term: number | null;
    page: number;
    summary: PortalAttendanceSummary | null;
    days: PortalAttendanceDay[];
    more: boolean;
}

const PILL: Record<PortalAttendanceDay['status'], { variant: StatusVariant; label: string }> = {
    present: { variant: 'success', label: 'Present' },
    late: { variant: 'warning', label: 'Late' },
    absent: { variant: 'error', label: 'Absent' },
    excused: { variant: 'pending', label: 'Excused' },
};

/** The live register for one term: totals and recent days, status and date only. */
export default function PortalAttendance({ child, switcher, terms, term, page, summary, days, more }: Props) {
    const base = `/portal/children/${child.id}/attendance`;
    const stats: [string, number][] = summary
        ? [
              ['Present', summary.present],
              ['Late', summary.late],
              ['Absent', summary.absent],
              ['Excused', summary.excused],
          ]
        : [];
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="attendance">
            <Head title={`Attendance: ${child.name}`} />
            <h1 className="mb-1 text-2xl font-bold tracking-tight">Attendance</h1>
            <p className="text-muted-foreground mb-4 text-sm">
                Live register. Your child&apos;s report card shows the term total the school confirmed.
            </p>

            {terms.length === 0 || summary === null ? (
                <EmptyState
                    icon={CalendarCheck}
                    title="No register yet"
                    description="Attendance appears here once the school has taken the register."
                />
            ) : (
                <div className="space-y-4">
                    {terms.length > 1 && (
                        <nav aria-label="Term" className="flex flex-wrap gap-2">
                            {terms.map((t) => (
                                <Button key={t.id} variant={t.id === term ? 'default' : 'outline'} asChild className="min-h-11">
                                    <Link href={`${base}?term=${t.id}`} aria-current={t.id === term ? 'true' : undefined}>
                                        {t.label}
                                    </Link>
                                </Button>
                            ))}
                        </nav>
                    )}
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {stats.map(([label, n]) => (
                            <div key={label} className="bg-card rounded-xl border p-4">
                                <dt className="text-muted-foreground text-sm">{label}</dt>
                                <dd className="text-2xl font-bold tabular-nums">{n}</dd>
                            </div>
                        ))}
                    </dl>
                    {summary.rate !== null && (
                        <p className="text-sm">
                            Present or late on {summary.rate}% of {summary.total} recorded days.
                        </p>
                    )}
                    <section className="bg-card rounded-xl border" aria-labelledby="recent-days">
                        <h2 id="recent-days" className="border-b p-4 font-medium">
                            Recent days
                        </h2>
                        <ul className="divide-y">
                            {days.map((d) => (
                                <li key={d.date} className="flex min-h-11 items-center justify-between gap-3 p-3">
                                    <span className="text-sm">{d.date}</span>
                                    <StatusPill variant={PILL[d.status].variant}>{PILL[d.status].label}</StatusPill>
                                </li>
                            ))}
                        </ul>
                    </section>
                    {(page > 1 || more) && (
                        <div className="flex justify-between">
                            {page > 1 ? (
                                <Button variant="outline" asChild className="min-h-11">
                                    <Link href={`${base}?term=${term}&page=${page - 1}`}>Newer days</Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {more && (
                                <Button variant="outline" asChild className="min-h-11">
                                    <Link href={`${base}?term=${term}&page=${page + 1}`}>Older days</Link>
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            )}
        </PortalLayout>
    );
}
