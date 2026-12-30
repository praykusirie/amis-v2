import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CalendarClock, CircleAlert, Eye, FileCheck2, Plus, Undo2 } from 'lucide-react';

type Show = 'all' | 'active' | 'overdue' | 'withdrawn';

export interface PostRow {
    uuid: string;
    title: string;
    kind: 'homework' | 'worksheet';
    status: 'active' | 'withdrawn';
    class: string;
    subject: string;
    section: string;
    author: string | null;
    due_date: string | null;
    due_state: 'overdue' | 'today' | null;
    files: number;
    updated: string;
}

interface Props {
    year: string;
    posts: Paginated<PostRow>;
    kpi: { active: number; due_week: number; overdue: number; withdrawn: number };
    chips: Record<Show, number>;
    filters: { show: Show | null };
    can_post: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Homework', href: '/homework' }];

export function DuePill({ state }: { state: PostRow['due_state'] }) {
    if (state === 'overdue') return <StatusPill variant="warning">Overdue</StatusPill>;
    if (state === 'today') return <StatusPill variant="pending">Due today</StatusPill>;
    return null;
}

export default function HomeworkIndex({ year, posts, kpi, chips, filters, can_post }: Props) {
    const { busy, visit } = useTableQuery('/homework', { show: filters.show ?? undefined });
    const show = filters.show ?? 'all';

    const columns: Column<PostRow>[] = [
        { id: 'title', header: 'Title', cell: (r) => <span className="font-medium">{r.title}</span> },
        { id: 'kind', header: 'Type', cell: (r) => (r.kind === 'homework' ? 'Homework' : 'Worksheet') },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        {
            id: 'due',
            header: 'Due',
            cell: (r) => (
                <span className="flex flex-wrap items-center gap-2">
                    {r.due_date ?? <span className="text-muted-foreground">No due date</span>}
                    <DuePill state={r.due_state} />
                </span>
            ),
        },
        { id: 'files', header: 'Files', cell: (r) => r.files },
        {
            id: 'status',
            header: 'Status',
            cell: (r) =>
                r.status === 'active' ? <StatusPill variant="success">Posted</StatusPill> : <StatusPill variant="inactive">Withdrawn</StatusPill>,
        },
        { id: 'author', header: 'Posted by', cell: (r) => r.author ?? '' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Homework" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Homework and worksheets"
                    description={`Posts for your classes, ${year}. Parents see them once the parent portal opens for your class.`}
                    action={
                        can_post ? (
                            <Button asChild className="max-md:h-11">
                                <Link href="/homework/create">
                                    <Plus aria-hidden /> New post
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Posted" value={kpi.active} icon={FileCheck2} tone="success" hint="Active posts" />
                    <StatCard label="Due in 7 days" value={kpi.due_week} icon={CalendarClock} tone="info" hint="Including today" />
                    <StatCard label="Past due date" value={kpi.overdue} icon={CircleAlert} tone="warning" hint="Still posted" />
                    <StatCard label="Withdrawn" value={kpi.withdrawn} icon={Undo2} tone="brand" hint="Hidden from parents" />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Show"
                            value={show}
                            onChange={(key) => visit({ show: key === 'all' ? undefined : key })}
                            chips={[
                                { key: 'all', label: 'All', count: chips.all },
                                { key: 'active', label: 'Posted', count: chips.active },
                                { key: 'overdue', label: 'Past due date', count: chips.overdue },
                                { key: 'withdrawn', label: 'Withdrawn', count: chips.withdrawn },
                            ]}
                        />
                    }
                >
                    <DataTable
                        flush
                        caption="Homework and worksheets"
                        columns={columns}
                        rows={posts.data}
                        getRowKey={(r) => r.uuid}
                        busy={busy}
                        pagination={posts}
                        noun="posts"
                        actions={(r) => (
                            <IconRowActions
                                label={r.title}
                                actions={[{ label: 'Open post', icon: Eye, href: `/homework/${r.uuid}`, primary: true }]}
                            />
                        )}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">{r.title}</p>
                                <p className="text-muted-foreground text-sm">
                                    {r.class}, {r.subject}
                                </p>
                                <p className="text-sm">{r.due_date ? `Due ${r.due_date}` : 'No due date'}</p>
                                <DuePill state={r.due_state} />
                            </div>
                        )}
                        empty={{
                            title: 'No homework yet',
                            description: can_post
                                ? 'Choose "New post" to give your class homework or a worksheet.'
                                : 'Posts for the classes you lead appear here.',
                            onClearFilters: filters.show ? () => visit({ show: undefined }) : undefined,
                        }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
