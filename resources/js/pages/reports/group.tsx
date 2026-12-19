import { PageHeader } from '@/components/page-header';
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

interface Props {
    group: { key: string; label: string };
    reports: { key: string; title: string; description: string; href: string }[];
}

export default function ReportGroup({ group, reports }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: '#' },
                { title: group.label, href: `/reports/${group.key}` },
            ]}
        >
            <Head title={`${group.label} reports`} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title={group.label} description="Choose a report. Every report can be filtered, sorted and exported." />
                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {reports.map((r) => (
                        <li key={r.key}>
                            <Link href={r.href} className="focus-visible:ring-ring block rounded-xl focus-visible:ring-2 focus-visible:outline-none">
                                <Card className="hover:bg-muted/40 h-full transition-colors">
                                    <CardHeader>
                                        <CardTitle>{r.title}</CardTitle>
                                        <CardDescription>{r.description}</CardDescription>
                                    </CardHeader>
                                </Card>
                            </Link>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
