import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Lock, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: number;
    title: string;
    section: string;
    term: string;
    opens: string;
    closes: string;
    state: 'open' | 'upcoming' | 'closed';
    countdown: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Exam windows', href: '/exams/windows' }];

function StatePill({ row }: { row: Row }) {
    return <StatusPill variant={row.state === 'open' ? 'success' : row.state === 'upcoming' ? 'pending' : 'inactive'}>{row.countdown}</StatusPill>;
}

export default function ExamWindows({ windows }: { windows: Row[] }) {
    const [closing, setClosing] = useState<Row | null>(null);
    const columns: Column<Row>[] = [
        { id: 'title', header: 'Title', cell: (r) => <span className="font-medium">{r.title}</span> },
        { id: 'section', header: 'Section', cell: (r) => r.section },
        { id: 'term', header: 'Term', cell: (r) => r.term },
        { id: 'opens', header: 'Opens', cell: (r) => r.opens },
        { id: 'closes', header: 'Closes', cell: (r) => r.closes },
        { id: 'state', header: 'Status', cell: (r) => <StatePill row={r} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Exam windows" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Exam submission windows"
                    description="When teachers of a section may send exam papers."
                    action={
                        <Button asChild className="max-md:h-11">
                            <Link href="/exams/windows/create">
                                <Plus aria-hidden /> Open a window
                            </Link>
                        </Button>
                    }
                />
                <ListCard>
                    <DataTable
                        flush
                        caption="Exam submission windows"
                        columns={columns}
                        rows={windows}
                        getRowKey={(r) => r.id}
                        actions={(r) => (
                            <IconRowActions
                                label={`${r.title}, ${r.section}`}
                                actions={[
                                    { label: 'Edit window', icon: Pencil, href: `/exams/windows/${r.id}/edit`, primary: true },
                                    ...(r.state === 'closed' ? [] : [{ label: 'Close now', icon: Lock, onSelect: () => setClosing(r) }]),
                                ]}
                            />
                        )}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">{r.title}</p>
                                <p className="text-muted-foreground text-sm">
                                    {r.section}, {r.term}
                                </p>
                                <p className="text-sm">
                                    {r.opens} to {r.closes}
                                </p>
                                <StatePill row={r} />
                            </div>
                        )}
                        empty={{ title: 'No windows yet', description: 'Open a window so teachers can send exam papers.' }}
                    />
                </ListCard>
            </div>
            <ConfirmDialog
                open={closing !== null}
                onOpenChange={(o) => !o && setClosing(null)}
                title={`Close ${closing?.title ?? 'this window'}?`}
                description="Teachers can no longer send papers for this section. You can open it again by editing it."
                confirmLabel="Close window"
                cancelLabel="Keep open"
                onConfirm={() => router.post(`/exams/windows/${closing?.id}/close`, {}, { preserveScroll: true })}
            />
        </AppLayout>
    );
}
