import { LeadersDashboard } from '@/components/dashboard/leaders-dashboard';
import { TeacherDashboard } from '@/components/dashboard/teacher-dashboard';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type HomeCard } from '@/types/attendance';
import { type LeadersDashboardData, type TeacherDashboardData } from '@/types/dashboard';
import { Deferred, Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard({
    kind,
    teacher,
    leader,
    attendance_cards,
    print_cards,
}: {
    kind?: 'teacher' | 'leader' | 'plain';
    teacher?: TeacherDashboardData;
    leader?: LeadersDashboardData;
    attendance_cards?: HomeCard[];
    print_cards?: HomeCard[];
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Dashboard"
                    description={
                        kind === 'teacher'
                            ? 'Your classes, your work and what to do next.'
                            : kind === 'leader'
                              ? 'Your school today and what needs a decision.'
                              : 'Your school at a glance.'
                    }
                />
                {kind === 'leader' ? (
                    <Deferred data="leader" fallback={<TeacherSkeleton />}>
                        {leader ? <LeadersDashboard data={leader} /> : null}
                    </Deferred>
                ) : kind === 'teacher' ? (
                    <Deferred data="teacher" fallback={<TeacherSkeleton />}>
                        {teacher ? <TeacherDashboard data={teacher} /> : null}
                    </Deferred>
                ) : (
                    <Deferred data={['attendance_cards', 'print_cards']} fallback={<CardsSkeleton />}>
                        <HomeCards cards={[...(attendance_cards ?? []), ...(print_cards ?? [])]} />
                    </Deferred>
                )}
                {(kind === 'teacher' || kind === 'leader') && !!print_cards?.length && (
                    <div className="mt-6">
                        <HomeCards cards={print_cards} />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function TeacherSkeleton() {
    return (
        <div aria-busy="true" className="space-y-6">
            <p role="status" className="sr-only">
                Loading your work
            </p>
            <div aria-hidden className="space-y-6">
                <Skeleton className="h-24 motion-reduce:animate-none" />
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {[0, 1, 2, 3].map((i) => (
                        <Skeleton key={i} className="h-28 motion-reduce:animate-none" />
                    ))}
                </div>
                <Skeleton className="h-48 motion-reduce:animate-none" />
            </div>
        </div>
    );
}

function CardsSkeleton() {
    return (
        <div aria-busy="true" className="mb-4">
            <p role="status" className="sr-only">
                Loading your cards
            </p>
            <div aria-hidden className="grid gap-4 md:grid-cols-3">
                <Skeleton className="h-32 motion-reduce:animate-none" />
            </div>
        </div>
    );
}

/** One metric, one sentence, one next action per card. */
function HomeCards({ cards }: { cards: HomeCard[] }) {
    if (cards.length === 0) {
        return <EmptyState title="Nothing for you on this page yet" description="Use the menu on the left for the pages you work in." />;
    }

    return (
        <div className="mb-4 grid gap-4 md:grid-cols-3">
            {cards.map((c) => (
                <Card key={c.key}>
                    <CardContent className="p-4">
                        <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{c.label}</p>
                        <p className="mt-1 text-2xl font-semibold tabular-nums">{c.value}</p>
                        <p className="text-muted-foreground mt-1 text-sm">{c.hint}</p>
                        <Button asChild variant="outline" className="mt-3 max-md:h-11">
                            <Link href={c.href}>{c.action}</Link>
                        </Button>
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}
