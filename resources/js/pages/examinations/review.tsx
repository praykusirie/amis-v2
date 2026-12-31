import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { Check, Eye, X } from 'lucide-react';
import { useState } from 'react';
import { DecisionDialog, type Decision } from './decision-dialog';

interface Paper {
    uuid: string;
    title: string;
    class: string;
    subject: string;
    teacher: string | null;
    copies: number;
    needed_by: string;
}

interface Excuse {
    id: number;
    teacher: string | null;
    window: string;
    class: string;
    subject: string;
    reason: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Review papers', href: '/exams/review' }];

export default function ExamReview({ papers, excuses }: { papers: Paginated<Paper>; excuses: Excuse[] }) {
    const { busy } = useTableQuery('/exams/review', {});
    const errors = usePage().props.errors as Record<string, string>;
    const [decision, setDecision] = useState<Decision | null>(null);

    const columns: Column<Paper>[] = [
        { id: 'title', header: 'Title', cell: (r) => <span className="font-medium">{r.title}</span> },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        { id: 'teacher', header: 'Teacher', cell: (r) => r.teacher },
        { id: 'copies', header: 'Copies', cell: (r) => r.copies },
        { id: 'needed', header: 'Needed by', cell: (r) => r.needed_by },
    ];
    const excuseColumns: Column<Excuse>[] = [
        { id: 'teacher', header: 'Teacher', cell: (r) => <span className="font-medium">{r.teacher}</span> },
        { id: 'window', header: 'Window', cell: (r) => r.window },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        { id: 'reason', header: 'Reason', cell: (r) => <span className="whitespace-pre-line">{r.reason}</span> },
    ];
    const excuseActions = (r: Excuse) => (
        <IconRowActions
            label={`${r.teacher}, ${r.subject}`}
            actions={[
                {
                    label: 'Approve request',
                    icon: Check,
                    primary: true,
                    onSelect: () =>
                        setDecision({ url: `/exams/excuses/${r.id}/decide`, decision: 'approved', name: `the request from ${r.teacher}` }),
                },
                {
                    label: 'Refuse request',
                    icon: X,
                    primary: true,
                    onSelect: () =>
                        setDecision({ url: `/exams/excuses/${r.id}/decide`, decision: 'rejected', name: `the request from ${r.teacher}` }),
                },
            ]}
        />
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Review papers" />
            <div className="space-y-6 px-4 py-6 sm:px-6">
                <PageHeader title="Review papers" description="Exam papers and late requests waiting for your decision." />
                {errors.note && (
                    <p role="alert" className="text-destructive text-sm">
                        {errors.note}
                    </p>
                )}

                <ListCard>
                    <DataTable
                        flush
                        caption="Papers waiting for review"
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
                                    {r.class}, {r.subject}. {r.teacher}
                                </p>
                                <p className="text-sm">
                                    {r.copies} copies, needed by {r.needed_by}
                                </p>
                            </div>
                        )}
                        empty={{ title: 'Nothing to review', description: 'New papers from your sections appear here.' }}
                    />
                </ListCard>

                <section aria-labelledby="late-requests">
                    <h2 id="late-requests" className="mb-2 text-sm font-semibold">
                        Late requests
                    </h2>
                    <ListCard>
                        <DataTable
                            flush
                            caption="Late requests"
                            columns={excuseColumns}
                            rows={excuses}
                            getRowKey={(r) => r.id}
                            actions={excuseActions}
                            mobileCard={(r) => (
                                <div className="space-y-1">
                                    <p className="font-medium">{r.teacher}</p>
                                    <p className="text-muted-foreground text-sm">
                                        {r.window}. {r.class}, {r.subject}
                                    </p>
                                    <p className="text-sm whitespace-pre-line">{r.reason}</p>
                                </div>
                            )}
                            empty={{ title: 'No late requests', description: 'Requests from teachers who missed a window appear here.' }}
                        />
                    </ListCard>
                </section>

                <DecisionDialog decision={decision} onClose={() => setDecision(null)} field="note" label="Note" />
            </div>
        </AppLayout>
    );
}
