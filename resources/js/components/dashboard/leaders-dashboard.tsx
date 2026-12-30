import { TodoList } from '@/components/dashboard/todo-list';
import { EmptyState } from '@/components/empty-state';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { barPercent, presentHint, presentValue, weekdayLabel } from '@/lib/leaders-dashboard';
import { greetingFor } from '@/lib/teacher-dashboard';
import { type SharedData } from '@/types';
import { type LeadersDashboardData } from '@/types/dashboard';
import { Link, usePage } from '@inertiajs/react';
import { CalendarCheck, ClipboardList, FileCheck2, LogOut, Users } from 'lucide-react';

const ACTION_ICONS = { attendance: CalendarCheck, cards: FileCheck2, students: Users, withdrawals: LogOut } as const;

/** The leader's morning: the school, section or band in numbers, then what needs a decision. Every number comes from the page it links to. */
export function LeadersDashboard({ data }: { data: LeadersDashboardData }) {
    const { auth } = usePage<SharedData>().props;
    const first = (auth.user.name ?? '').split(' ')[0];
    const { cards } = data;
    const dash = (n: number | null) => (n === null ? '—' : n);

    return (
        <div className="space-y-6">
            <Card>
                <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        <h2 className="text-xl font-bold">
                            {greetingFor(new Date().getHours())}
                            {first ? `, ${first}` : ''}
                        </h2>
                        <p className="text-muted-foreground mt-1 text-sm">{data.scope || 'Your section'}</p>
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

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    label="Present today"
                    value={presentValue(cards.present)}
                    icon={CalendarCheck}
                    tone="info"
                    hint={presentHint(cards.present)}
                />
                <StatCard
                    label="Classes with no register"
                    value={dash(cards.unrecorded)}
                    icon={ClipboardList}
                    tone="warning"
                    hint="On a school day this term."
                />
                {cards.cards_waiting !== null && (
                    <StatCard
                        label="Report cards waiting"
                        value={cards.cards_waiting}
                        icon={FileCheck2}
                        tone="brand"
                        hint="Ready and not yet approved."
                    />
                )}
                {cards.withdrawals !== null && (
                    <StatCard label="Withdrawal requests" value={cards.withdrawals} icon={LogOut} tone="success" hint="Waiting for a decision." />
                )}
            </div>

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <StudentsBySection sections={data.sections} />
                    <WeekStrip week={data.week} />
                </div>
                <TodoList todo={data.todo} />
            </div>
        </div>
    );
}

function StudentsBySection({ sections }: { sections: LeadersDashboardData['sections'] }) {
    const max = Math.max(0, ...sections.map((s) => s.students));
    return (
        <section aria-labelledby="by-section" className="space-y-3">
            <h2 id="by-section" className="text-base font-semibold">
                Students by section
            </h2>
            {sections.length === 0 ? (
                <EmptyState title="No sections in your scope" description="When sections are assigned to you, their pupils appear here." />
            ) : (
                <Card>
                    <CardContent className="space-y-4 p-4">
                        {sections.map((s) => (
                            <div key={s.code}>
                                <div className="flex items-baseline justify-between gap-3 text-sm">
                                    <span className="font-medium">{s.name}</span>
                                    <span className="text-muted-foreground tabular-nums">{s.students} active</span>
                                </div>
                                <div
                                    role="progressbar"
                                    aria-label={`${s.name}: ${s.students} active students`}
                                    aria-valuemin={0}
                                    aria-valuemax={max}
                                    aria-valuenow={s.students}
                                    className="bg-muted mt-1 h-1.5 overflow-hidden rounded-full"
                                >
                                    <div className="bg-primary h-full rounded-full" style={{ width: `${barPercent(s.students, max)}%` }} />
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}
        </section>
    );
}

function WeekStrip({ week }: { week: LeadersDashboardData['week'] }) {
    return (
        <section aria-labelledby="this-week" className="space-y-3">
            <h2 id="this-week" className="text-base font-semibold">
                Attendance this week
            </h2>
            {week.length === 0 ? (
                <EmptyState title="No school days yet this week" description="Percent present appears here once a register is recorded." />
            ) : (
                <Card>
                    <CardContent className="p-4">
                        <ul className="grid grid-cols-5 gap-3">
                            {week.map((d) => (
                                <li key={d.date} className="bg-muted/50 rounded-lg p-3 text-center">
                                    <p className="text-muted-foreground text-xs">{weekdayLabel(d.date)}</p>
                                    <p className="mt-1 text-lg font-bold tabular-nums">{d.pct === null ? '—' : `${d.pct}%`}</p>
                                    <p className="text-muted-foreground text-xs">{d.pct === null ? 'No register' : 'present'}</p>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            )}
        </section>
    );
}
