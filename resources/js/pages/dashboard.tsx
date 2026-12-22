import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type HomeCard } from '@/types/attendance';
import { Deferred, Head, Link } from '@inertiajs/react';
import { BookOpen, Briefcase, Users } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard({ attendance_cards }: { attendance_cards?: HomeCard[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Dashboard" description="Your school at a glance." />
                <Deferred data="attendance_cards" fallback={<CardsSkeleton />}>
                    <HomeCards cards={attendance_cards ?? []} />
                </Deferred>
                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="Students" value="—" hint="Not available yet." icon={Users} />
                    <StatCard label="Classes" value="—" hint="Not available yet." icon={BookOpen} />
                    <StatCard label="Staff" value="—" hint="Not available yet." icon={Briefcase} />
                </div>
            </div>
        </AppLayout>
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
        return null;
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
