import { EmptyState } from '@/components/empty-state';
import { IconTile } from '@/components/icon-tile';
import { ProgressRing } from '@/components/progress-ring';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { greetingFor, percentDone, workText } from '@/lib/teacher-dashboard';
import { type SharedData } from '@/types';
import { type TeacherClassRow, type TeacherDashboardData } from '@/types/dashboard';
import { Link, usePage } from '@inertiajs/react';
import { BookOpenCheck, CalendarCheck, ClipboardList, MessageSquareText, PencilLine, Star, Users } from 'lucide-react';

const ACTION_ICONS = {
    attendance: CalendarCheck,
    marks: PencilLine,
    cpa: Star,
    skills: Star,
    comments: MessageSquareText,
    'subject-comments': MessageSquareText,
} as const;

/** The teacher's own morning: what to do today, then each class with real progress. Every number comes from the grids' own rules. */
export function TeacherDashboard({ data }: { data: TeacherDashboardData }) {
    const { auth } = usePage<SharedData>().props;
    const first = (auth.user.name ?? '').split(' ')[0];
    const { totals } = data;

    return (
        <div className="space-y-6">
            <Card>
                <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        <h2 className="text-xl font-bold">
                            {greetingFor(new Date().getHours())}
                            {first ? `, ${first}` : ''}
                        </h2>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {data.roles.map((r) => (
                                <StatusPill key={r} variant="inactive">
                                    {r}
                                </StatusPill>
                            ))}
                        </div>
                    </div>
                    {data.actions.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {data.actions.map((a, i) => {
                                const Icon = ACTION_ICONS[a.key as keyof typeof ACTION_ICONS] ?? ClipboardList;
                                return (
                                    <Button key={a.key} asChild variant={i === 0 ? 'default' : 'outline'} className="max-md:h-11">
                                        <Link href={a.href}>
                                            <Icon aria-hidden />
                                            {a.label}
                                        </Link>
                                    </Button>
                                );
                            })}
                        </div>
                    )}
                </CardContent>
            </Card>

            {data.classes.length === 0 ? (
                <EmptyState
                    icon={BookOpenCheck}
                    title="No classes assigned to you yet"
                    description="When an administrator assigns you a class or a subject, your work will appear here."
                />
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard
                            label="Registers to record"
                            value={totals.registers}
                            icon={CalendarCheck}
                            tone="info"
                            hint="Today, in your classes."
                        />
                        <StatCard
                            label="Marks to enter"
                            value={totals.marks}
                            icon={PencilLine}
                            tone="brand"
                            hint="Cells still empty in your subjects."
                        />
                        <StatCard
                            label="Ratings missing"
                            value={totals.ratings}
                            icon={Star}
                            tone="warning"
                            hint="CPA and skill ratings still to give."
                        />
                        <StatCard
                            label="Comments to write"
                            value={totals.comments}
                            icon={MessageSquareText}
                            tone="success"
                            hint="Pupils without a comment yet."
                        />
                    </div>

                    <div className="grid gap-6 lg:grid-cols-3">
                        <section aria-labelledby="my-classes" className="space-y-3 lg:col-span-2">
                            <h2 id="my-classes" className="text-base font-semibold">
                                My classes
                            </h2>
                            <ul className="space-y-3">
                                {data.classes.map((row) => (
                                    <ClassCard key={row.id} row={row} />
                                ))}
                            </ul>
                        </section>

                        <div className="space-y-6">
                            <TodoList todo={data.todo} />
                            <TermProgress data={data} />
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}

function ClassCard({ row }: { row: TeacherClassRow }) {
    const lines: { label: string; text: string; pct: number | null }[] = [];
    if (row.marks) {
        lines.push({ label: 'Marks', text: workText(row.marks, 'entered'), pct: percentDone(row.marks) });
    }
    if (row.ratings) {
        lines.push({ label: 'Ratings', text: workText(row.ratings, 'given'), pct: percentDone(row.ratings) });
    }
    if (row.comments) {
        lines.push({ label: 'Comments', text: workText(row.comments, 'written'), pct: percentDone(row.comments) });
    }

    return (
        <li>
            <Card>
                <CardContent className="space-y-3 p-4">
                    <div className="flex items-start gap-3">
                        <IconTile icon={Users} />
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-semibold">{row.name}</p>
                            <p className="text-muted-foreground text-sm">
                                {row.section} · {row.students} {row.students === 1 ? 'pupil' : 'pupils'} · {row.roles.join(', ')}
                            </p>
                        </div>
                        {row.register === 'to_record' && <StatusPill variant="warning">Register to record</StatusPill>}
                        {row.register === 'recorded' && <StatusPill variant="success">Register recorded</StatusPill>}
                    </div>
                    {lines.length > 0 && (
                        <dl className="grid gap-3 sm:grid-cols-3">
                            {lines.map((l) => (
                                <div key={l.label}>
                                    <dt className="text-muted-foreground text-xs">{l.label}</dt>
                                    <dd className="text-sm font-medium tabular-nums">{l.text}</dd>
                                    <div
                                        role="progressbar"
                                        aria-label={`${l.label} progress for ${row.name}`}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={l.pct ?? 0}
                                        className="bg-muted mt-1 h-1.5 overflow-hidden rounded-full"
                                    >
                                        <div className="bg-primary h-full rounded-full" style={{ width: `${l.pct ?? 0}%` }} />
                                    </div>
                                </div>
                            ))}
                        </dl>
                    )}
                </CardContent>
            </Card>
        </li>
    );
}

function TodoList({ todo }: { todo: TeacherDashboardData['todo'] }) {
    return (
        <section aria-labelledby="my-todo" className="space-y-3">
            <h2 id="my-todo" className="text-base font-semibold">
                To do
            </h2>
            <Card>
                <CardContent className="p-0">
                    {todo.length === 0 ? (
                        <p className="text-muted-foreground p-4 text-sm">Nothing waiting for you. Everything in your classes is up to date.</p>
                    ) : (
                        <ul className="divide-y">
                            {todo.map((t) => (
                                <li key={t.key} className="flex items-center justify-between gap-3 p-4">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">{t.label}</p>
                                        <p className="text-muted-foreground truncate text-xs">{t.hint}</p>
                                    </div>
                                    <Button asChild variant="outline" size="sm" className="shrink-0 max-md:h-11">
                                        <Link href={t.href}>{t.action}</Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}

function TermProgress({ data }: { data: TeacherDashboardData }) {
    const pct = percentDone(data.progress ? { filled: data.progress.entered, expected: data.progress.expected } : null);
    return (
        <section aria-labelledby="my-term" className="space-y-3">
            <h2 id="my-term" className="text-base font-semibold">
                This term
            </h2>
            <Card>
                <CardContent className="flex items-center gap-4 p-4">
                    {pct === null ? (
                        <p className="text-muted-foreground text-sm">Nothing to measure yet for this term.</p>
                    ) : (
                        <>
                            <ProgressRing value={pct} label="Term work entered" />
                            <p className="text-muted-foreground text-sm">
                                {data.progress?.entered} of {data.progress?.expected} marks and ratings entered across your classes.
                            </p>
                        </>
                    )}
                </CardContent>
            </Card>
        </section>
    );
}
