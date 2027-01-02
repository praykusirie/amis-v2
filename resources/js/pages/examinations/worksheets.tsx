import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { NeededBy, PaperStatusPill, type PaperRow } from './status';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Print worksheets', href: '/exams/worksheets' }];

export default function Worksheets({ papers }: { papers: Paginated<PaperRow> }) {
    const { busy } = useTableQuery('/exams/worksheets', {});
    const columns: Column<PaperRow>[] = [
        { id: 'title', header: 'Title', cell: (r) => <span className="font-medium">{r.title}</span> },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        { id: 'copies', header: 'Copies', cell: (r) => r.copies },
        { id: 'needed', header: 'Needed by', cell: (r) => <NeededBy date={r.needed_by} past={r.past_needed_by} /> },
        { id: 'status', header: 'Status', cell: (r) => <PaperStatusPill status={r.status} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Print worksheets" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Print worksheets"
                    description="Worksheets and homework sheets you sent to the print coordinator."
                    action={
                        <Button asChild className="max-md:h-11">
                            <Link href="/exams/worksheets/create">
                                <Plus aria-hidden /> Send a worksheet
                            </Link>
                        </Button>
                    }
                />
                <ListCard>
                    <DataTable
                        flush
                        caption="Worksheets sent to print"
                        columns={columns}
                        rows={papers.data}
                        getRowKey={(r) => r.uuid}
                        busy={busy}
                        pagination={papers}
                        noun="worksheets"
                        actions={(r) => (
                            <IconRowActions label={r.title} actions={[{ label: 'Open', icon: Eye, href: `/exams/${r.uuid}`, primary: true }]} />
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
                        empty={{ title: 'Nothing sent yet', description: 'Send a worksheet and it appears here.' }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
