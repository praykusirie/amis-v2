import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head } from '@inertiajs/react';
import { CheckCircle2, Clock, FileCheck2, Layers, NotebookPen, TriangleAlert } from 'lucide-react';

type State = 'not_set_up' | 'not_started' | 'in_progress' | 'waiting' | 'returned' | 'complete';
type Chip = 'all' | 'missing' | 'waiting' | 'returned' | 'complete';

interface Pair {
    class_id: number;
    subject_id: number;
    class: string;
    section: string;
    subject: string;
    teachers: string[];
    teacher_count: number;
    total: number;
    written: number;
    submitted: number;
    approved: number;
    rejected: number;
    state: State;
    written_pct: number | null;
    approved_pct: number | null;
}

interface Props {
    year: string;
    is_admin: boolean;
    terms: { id: number; name: string }[];
    term: { id: number; name: string };
    sections: { id: number; name: string }[];
    names_shown: boolean;
    pairs: Paginated<Pair>;
    kpi: { pairs: number; missing: number; waiting: number; written_pct: number | null; approved_pct: number | null };
    chips: Record<Chip, number>;
    filters: { chip: Chip | null; section: number | null };
}

const STATE: Record<State, { variant: StatusVariant; label: string }> = {
    not_set_up: { variant: 'inactive', label: 'Not set up' },
    not_started: { variant: 'inactive', label: 'Not started' },
    in_progress: { variant: 'pending', label: 'In progress' },
    waiting: { variant: 'warning', label: 'Waiting for approval' },
    returned: { variant: 'error', label: 'Returned' },
    complete: { variant: 'success', label: 'Approved' },
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Schemes of work', href: '/planning' },
    { title: 'Planning overview', href: '/planning/overview' },
];

const pct = (v: number | null) => (v === null ? '-' : `${v}%`);

/** The leaders' view: every assigned class and subject in scope, who is responsible and what is written, waiting or approved. Counts only, never scheme text. */
export default function PlanningOverview({ year, is_admin, terms, term, sections, names_shown, pairs, kpi, chips, filters }: Props) {
    const { busy, visit } = useTableQuery('/planning/overview', {
        term: is_admin ? term.id : undefined,
        chip: filters.chip ?? undefined,
        section: filters.section ?? undefined,
    });
    const chip = filters.chip ?? 'all';
    const href = (r: Pair) => `/planning/schemes/${r.class_id}/${r.subject_id}?term=${term.id}`;
    const who = (r: Pair) => (names_shown ? r.teachers.join(', ') || 'No teacher' : `${r.teacher_count} assigned`);

    const columns: Column<Pair>[] = [
        { id: 'class', header: 'Class', cell: (r) => <span className="font-medium">{r.class}</span> },
        { id: 'subject', header: 'Subject', cell: (r) => r.subject },
        { id: 'teacher', header: names_shown ? 'Teacher' : 'Teachers', cell: (r) => who(r) },
        { id: 'weeks', header: 'Counted rows', cell: (r) => (r.total === 0 ? <span className="text-muted-foreground">-</span> : r.total) },
        { id: 'written', header: 'Written', cell: (r) => `${r.written} (${pct(r.written_pct)})` },
        { id: 'approved', header: 'Approved', cell: (r) => `${r.approved} (${pct(r.approved_pct)})` },
        { id: 'waiting', header: 'Waiting', cell: (r) => r.submitted },
        { id: 'state', header: 'State', cell: (r) => <StatusPill variant={STATE[r.state].variant}>{STATE[r.state].label}</StatusPill> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Planning overview" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Planning overview"
                    description={`Who has written and who has been approved, by class and subject, ${year}. Only teaching rows are counted.`}
                    action={
                        is_admin ? (
                            <Select value={String(term.id)} onValueChange={(v) => visit({ term: v, chip: undefined, section: undefined })}>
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
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                {term.name}, {year}
                            </p>
                        )
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Class and subject pairs" value={kpi.pairs} icon={Layers} tone="info" hint="Assigned, in your scope" />
                    <StatCard label="Missing" value={kpi.missing} icon={TriangleAlert} tone="brand" hint="Not set up, or nothing written" />
                    <StatCard label="Waiting for approval" value={kpi.waiting} icon={Clock} tone="warning" hint="Submitted rows" />
                    <StatCard
                        label="Coverage"
                        value={`${pct(kpi.written_pct)} / ${pct(kpi.approved_pct)}`}
                        icon={CheckCircle2}
                        tone="success"
                        hint="Written / approved, of counted rows"
                    />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Show"
                            value={chip}
                            onChange={(key) => visit({ chip: key === 'all' ? undefined : key })}
                            chips={[
                                { key: 'all', label: 'All', count: chips.all },
                                { key: 'missing', label: 'Missing', count: chips.missing },
                                { key: 'waiting', label: 'Waiting for approval', count: chips.waiting },
                                { key: 'returned', label: 'Returned', count: chips.returned },
                                { key: 'complete', label: 'Approved', count: chips.complete },
                            ]}
                        />
                    }
                    toolbar={
                        sections.length > 1 ? (
                            <Select
                                value={filters.section ? String(filters.section) : 'all'}
                                onValueChange={(v) => visit({ section: v === 'all' ? undefined : v })}
                            >
                                <SelectTrigger className="w-44 max-md:h-11" aria-label="Section">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All sections</SelectItem>
                                    {sections.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : undefined
                    }
                >
                    <DataTable
                        flush
                        caption="Planning overview"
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
                                <p className="text-muted-foreground text-sm">{who(r)}</p>
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <StatusPill variant={STATE[r.state].variant}>{STATE[r.state].label}</StatusPill>
                                    <span className="text-muted-foreground inline-flex items-center gap-1">
                                        <FileCheck2 aria-hidden className="size-4" /> {r.written}/{r.total} written, {r.approved} approved
                                    </span>
                                </div>
                            </div>
                        )}
                        empty={{
                            title: 'No class and subject pairs here',
                            description: 'Pairs appear once teachers are assigned for the year in the classes you lead.',
                            onClearFilters: filters.chip || filters.section ? () => visit({ chip: undefined, section: undefined }) : undefined,
                        }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
