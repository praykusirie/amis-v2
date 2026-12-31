import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CircleAlert, Clock, Eye, FileCheck2, Plus, Printer, Timer } from 'lucide-react';
import { NeededBy, PaperStatusPill, STATUS_LABEL, type PaperRow, type PaperStatus } from './status';

export interface OpenWindow {
    id: number;
    title: string;
    section_id: number;
    section: string;
    closes: string;
    countdown: string;
    /** Null for an open window; the class:subject keys an excuse covers for a closed one. */
    only: string[] | null;
}

interface Props {
    papers: Paginated<PaperRow>;
    counts: Record<PaperStatus | 'all', number>;
    filters: { status: PaperStatus | null };
    windows: OpenWindow[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Exam papers', href: '/exams' }];

export default function ExamIndex({ papers, counts, filters, windows }: Props) {
    const { busy, visit } = useTableQuery('/exams', { status: filters.status ?? undefined });

    const columns: Column<PaperRow>[] = [
        { id: 'title', header: 'Title', cell: (r) => <span className="font-medium">{r.title}</span> },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        { id: 'copies', header: 'Copies', cell: (r) => r.copies },
        { id: 'needed', header: 'Needed by', cell: (r) => <NeededBy date={r.needed_by} past={r.past_needed_by} /> },
        { id: 'status', header: 'Status', cell: (r) => <PaperStatusPill status={r.status} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Exam papers" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Exam papers"
                    description="Send a paper for review and follow it to printing."
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" className="max-md:h-11">
                                <Link href="/exams/excuses">
                                    <Clock aria-hidden /> Late requests
                                </Link>
                            </Button>
                            <Button asChild className="max-md:h-11">
                                <Link href="/exams/create">
                                    <Plus aria-hidden /> Submit a paper
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Waiting for review" value={counts.submitted} icon={Clock} tone="info" hint="With a reviewer" />
                    <StatCard label="Waiting to print" value={counts.approved} icon={Printer} tone="brand" hint="Approved" />
                    <StatCard label="Printed" value={counts.printed} icon={FileCheck2} tone="success" hint="Done" />
                    <StatCard label="Rejected" value={counts.rejected} icon={CircleAlert} tone="warning" hint="See the reviewer comment" />
                </div>

                {windows.length > 0 && (
                    <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {windows.map((w) => (
                            <StatCard key={w.id} label={`${w.title}, ${w.section}`} value={w.countdown} icon={Timer} tone="info" hint={w.closes} />
                        ))}
                    </div>
                )}

                <ListCard
                    chips={
                        <QuickChips
                            label="Status"
                            value={filters.status ?? 'all'}
                            onChange={(key) => visit({ status: key === 'all' ? undefined : key })}
                            chips={[
                                { key: 'all', label: 'All', count: counts.all },
                                ...(Object.keys(STATUS_LABEL) as PaperStatus[]).map((s) => ({ key: s, label: STATUS_LABEL[s], count: counts[s] })),
                            ]}
                        />
                    }
                >
                    <DataTable
                        flush
                        caption="Exam papers"
                        columns={columns}
                        rows={papers.data}
                        getRowKey={(r) => r.uuid}
                        busy={busy}
                        pagination={papers}
                        noun="papers"
                        actions={(r) => (
                            <IconRowActions label={r.title} actions={[{ label: 'Open paper', icon: Eye, href: `/exams/${r.uuid}`, primary: true }]} />
                        )}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">{r.title}</p>
                                <p className="text-muted-foreground text-sm">
                                    {r.class}, {r.subject}. {r.copies} copies
                                </p>
                                <div className="text-sm">
                                    <NeededBy date={r.needed_by} past={r.past_needed_by} />
                                </div>
                                <PaperStatusPill status={r.status} />
                            </div>
                        )}
                        empty={{
                            title: 'No papers yet',
                            description:
                                windows.length > 0
                                    ? 'Choose "Submit a paper" to send one for review.'
                                    : 'No submission window is open for your classes.',
                            onClearFilters: filters.status ? () => visit({ status: undefined }) : undefined,
                        }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
