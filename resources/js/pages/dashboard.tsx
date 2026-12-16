import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { BookOpen, ClipboardCheck, Users } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Dashboard" description="Your school at a glance." />
                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard label="Students" value="—" hint="Not available yet." icon={Users} />
                    <StatCard label="Classes today" value="—" hint="Not available yet." icon={BookOpen} />
                    <StatCard label="Attendance to record" value="—" hint="Not available yet." icon={ClipboardCheck} />
                </div>
            </div>
        </AppLayout>
    );
}
