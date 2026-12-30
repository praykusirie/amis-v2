import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head } from '@inertiajs/react';
import { CheckCircle2, Clock, FilePen, NotebookPen, Undo2 } from 'lucide-react';

type Status = 'draft' | 'submitted' | 'approved' | 'rejected';
type Chip = 'all' | 'none' | Status;

interface Pair {
    class_id: number;
    subject_id: number;
    class: string;
    section: string;
    subject: string;
    counts: Record<Status, number>;
    total: number;
    can_write: boolean;
}

interface Props {
    year: string;
    terms: { id: number; name: string }[];
    term: number;
    pairs: Paginated<Pair>;
    classes: { id: number; name: string }[];
    kpi: Record<Status, number>;
    chips: Record<Chip, number>;
    filters: { status: Chip | null; class_id: number | null };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Schemes of work', href: '/planning' }];

export default function PlanningIndex({ year, terms, term, pairs, classes, kpi, chips, filters }: Props) {
    const { busy, visit } = useTableQuery('/planning', { term, status: filters.status ?? undefined, class_id: filters.class_id ?? undefined });
    const chip = filters.status ?? 'all';

    const columns: Column<Pair>[] = [
        { id: 'class', header: 'Class', cell: (r) => <span className="font-medium">{r.class}</span> },
        { id: 'subject', header: 'Subject', cell: (r) => r.subject },
        { id: 'section', header: 'Section', cell: (r) => r.section },
        { id: 'rows', header: 'Rows', cell: (r) => (r.total === 0 ? <span className="text-muted-foreground">Not set up</span> : r.total) },
        { id: 'draft', header: 'Drafts', cell: (r) => r.counts.draft },
        { id: 'submitted', header: 'Awaiting approval', cell: (r) => r.counts.submitted },
        { id: 'approved', header: 'Approved', cell: (r) => r.counts.approved },
        { id: 'rejected', header: 'Returned', cell: (r) => r.counts.rejected },
    ];
    const href = (r: Pair) => `/planning/schemes/${r.class_id}/${r.subject_id}?term=${term}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Schemes of work" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Schemes of work"
                    description={`Weekly plans by class and subject, ${year}.`}
                    action={
                        <Select value={String(term)} onValueChange={(v) => visit({ term: v, status: undefined, class_id: undefined })}>
                            <SelectTrigger className="w-40" aria-label="Term">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {terms.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Drafts" value={kpi.draft} icon={FilePen} tone="info" hint="Rows being written" />
                    <StatCard label="Awaiting approval" value={kpi.submitted} icon={Clock} tone="warning" hint="Submitted, not yet decided" />
                    <StatCard label="Approved" value={kpi.approved} icon={CheckCircle2} tone="success" hint="Signed off by a head" />
                    <StatCard label="Returned" value={kpi.rejected} icon={Undo2} tone="brand" hint="Sent back with a note" />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Show"
                            value={chip}
                            onChange={(key) => visit({ status: key === 'all' ? undefined : key })}
                            chips={[
                                { key: 'all', label: 'All', count: chips.all },
                                { key: 'none', label: 'Not set up', count: chips.none },
                                { key: 'draft', label: 'Drafts', count: chips.draft },
                                { key: 'submitted', label: 'Awaiting approval', count: chips.submitted },
                                { key: 'approved', label: 'Approved', count: chips.approved },
                                { key: 'rejected', label: 'Returned', count: chips.rejected },
                            ]}
                        />
                    }
                    toolbar={
                        classes.length > 1 ? (
                            <Select
                                value={filters.class_id ? String(filters.class_id) : 'all'}
                                onValueChange={(v) => visit({ class_id: v === 'all' ? undefined : v })}
                            >
                                <SelectTrigger className="w-44" aria-label="Class">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All classes</SelectItem>
                                    {classes.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : undefined
                    }
                >
                    <DataTable
                        flush
                        caption="Schemes of work"
                        columns={columns}
                        rows={pairs.data}
                        getRowKey={(r) => `${r.class_id}:${r.subject_id}`}
                        busy={busy}
                        pagination={pairs}
                        noun="class and subject pairs"
                        actions={(r) => (
                            <IconRowActions
                                label={`${r.class} ${r.subject}`}
                                actions={[{ label: 'Open scheme', icon: NotebookPen, href: href(r), primary: true }]}
                            />
                        )}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {r.class}, {r.subject}
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    {r.total === 0 ? 'Not set up' : `${r.counts.approved} of ${r.total} approved`}
                                </p>
                            </div>
                        )}
                        empty={{
                            title: 'No class and subject pairs here',
                            description: 'Pairs you teach, or lead as a head, appear here once teachers are assigned for the year.',
                            onClearFilters: filters.status || filters.class_id ? () => visit({ status: undefined, class_id: undefined }) : undefined,
                        }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
