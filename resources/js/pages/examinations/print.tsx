import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { TextField } from '@/components/form/text-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { CircleAlert, Copy, Eye, FileCheck2, Printer, RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { NeededBy, TypeChip } from './status';

interface Job {
    uuid: string;
    title: string;
    type: 'exam' | 'worksheet';
    class: string;
    subject: string;
    teacher: string | null;
    copies: number;
    copies_printed: number | null;
    needed_by: string;
    past_needed_by: boolean;
    instructions: string | null;
    printed_by: string | null;
    printed_at: string | null;
    print_count: number;
    batch: string | null;
}

interface Props {
    papers: Paginated<Job>;
    counts: { waiting: number; late: number; printed: number };
    sections: { id: number; name: string }[];
    filters: { tab: 'waiting' | 'printed'; section: number | null };
    max_copies: number;
    can_edit_copies: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Print queue', href: '/exams/print' }];

const send = (method: 'post' | 'put', url: string, data: object, onSuccess?: () => void) =>
    new Promise<void>((resolve) => {
        router[method](url, data as never, { preserveScroll: true, onSuccess, onFinish: () => resolve() });
    });

export default function PrintQueue({ papers, counts, sections, filters, max_copies, can_edit_copies }: Props) {
    const { busy, visit } = useTableQuery('/exams/print', { tab: filters.tab, section: filters.section ? String(filters.section) : undefined });
    const errors = usePage().props.errors as Record<string, string>;
    const waiting = filters.tab === 'waiting';
    const [selected, setSelected] = useState<string[]>([]);
    /** Copies printed, by job, while the "mark printed" dialog is open. */
    const [marking, setMarking] = useState<{ job: Job; copies: string }[]>([]);
    const [editing, setEditing] = useState<{ job: Job; copies: string } | null>(null);
    const [reprinting, setReprinting] = useState<Job | null>(null);

    // A selection never carries over to rows you can no longer see.
    useEffect(() => setSelected([]), [filters.tab, filters.section, papers.current_page]);

    const problem = errors.print ?? errors.copies_required ?? Object.entries(errors).find(([k]) => k.startsWith('items'))?.[1];
    const chosen = papers.data.filter((j) => selected.includes(j.uuid));
    const valid = (copies: string) => /^\d+$/.test(copies) && Number(copies) >= 1 && Number(copies) <= max_copies;
    const startMarking = (jobs: Job[]) => setMarking(jobs.map((job) => ({ job, copies: String(job.copies) })));
    const pick = (job: Job) => (
        <Checkbox
            aria-label={`Select ${job.title}`}
            checked={selected.includes(job.uuid)}
            onCheckedChange={(on) => setSelected((s) => (on ? [...s, job.uuid] : s.filter((u) => u !== job.uuid)))}
        />
    );

    const columns: Column<Job>[] = [
        ...(waiting ? [{ id: 'pick', header: 'Select', cell: pick }] : []),
        {
            id: 'title',
            header: 'Job',
            cell: (j) => (
                <div>
                    <p className="font-medium">{j.title}</p>
                    <TypeChip type={j.type} />
                </div>
            ),
        },
        { id: 'class', header: 'Class', cell: (j) => `${j.class}, ${j.subject}` },
        { id: 'teacher', header: 'Teacher', cell: (j) => j.teacher },
        { id: 'copies', header: 'Copies', cell: (j) => (waiting ? j.copies : `${j.copies_printed} of ${j.copies}`) },
        { id: 'needed', header: 'Needed by', cell: (j) => <NeededBy date={j.needed_by} past={j.past_needed_by} /> },
        waiting
            ? { id: 'notes', header: 'Instructions', cell: (j) => <span className="whitespace-pre-line">{j.instructions}</span> }
            : {
                  id: 'printed',
                  header: 'Printed',
                  cell: (j) => (
                      <div className="text-sm">
                          <p>
                              Printed by {j.printed_by}, {j.printed_at}
                          </p>
                          <p className="text-muted-foreground">
                              Batch {j.batch}. {j.print_count > 1 && <StatusPill variant="inactive">{`Printed ${j.print_count} times`}</StatusPill>}
                          </p>
                      </div>
                  ),
              },
    ];

    const actions = (j: Job) => (
        <IconRowActions
            label={j.title}
            actions={[
                { label: 'Open job', icon: Eye, href: `/exams/${j.uuid}`, primary: true },
                ...(waiting ? [{ label: 'Mark printed', icon: Printer, primary: true, onSelect: () => startMarking([j]) }] : []),
                ...(waiting && can_edit_copies
                    ? [{ label: 'Change copies', icon: Copy, onSelect: () => setEditing({ job: j, copies: String(j.copies) }) }]
                    : []),
                ...(waiting ? [] : [{ label: 'Reprint', icon: RotateCcw, primary: true, onSelect: () => setReprinting(j) }]),
            ]}
        />
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Print queue" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Print queue"
                    description="What to print, how many copies and by when."
                    action={
                        waiting ? (
                            <Button className="max-md:h-11" disabled={chosen.length === 0} onClick={() => startMarking(chosen)}>
                                <Printer aria-hidden /> Mark {chosen.length || ''} printed
                            </Button>
                        ) : undefined
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard label="Waiting to print" value={counts.waiting} icon={Printer} tone="brand" hint="Soonest first" />
                    <StatCard label="Past needed-by date" value={counts.late} icon={CircleAlert} tone="warning" hint="Still waiting" />
                    <StatCard label="Printed" value={counts.printed} icon={FileCheck2} tone="success" hint="Done" />
                </div>

                {problem && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {problem}
                    </p>
                )}

                <ListCard
                    chips={
                        <div className="flex flex-col gap-2">
                            <QuickChips
                                label="Queue"
                                value={filters.tab}
                                onChange={(key) => visit({ tab: key, section: filters.section ? String(filters.section) : undefined })}
                                chips={[
                                    { key: 'waiting', label: 'Waiting', count: counts.waiting },
                                    { key: 'printed', label: 'Printed', count: counts.printed },
                                ]}
                            />
                            {sections.length > 1 && (
                                <QuickChips
                                    label="Section"
                                    value={filters.section ? String(filters.section) : 'all'}
                                    onChange={(key) => visit({ tab: filters.tab, section: key === 'all' ? undefined : key })}
                                    chips={[{ key: 'all', label: 'All sections' }, ...sections.map((s) => ({ key: String(s.id), label: s.name }))]}
                                />
                            )}
                        </div>
                    }
                >
                    <DataTable
                        flush
                        caption="Print queue"
                        columns={columns}
                        rows={papers.data}
                        getRowKey={(j) => j.uuid}
                        busy={busy}
                        pagination={papers}
                        noun="jobs"
                        actions={actions}
                        mobileCard={(j) => (
                            <div className="space-y-1">
                                <div className="flex items-center gap-3">
                                    {waiting && pick(j)}
                                    <p className="font-medium">{j.title}</p>
                                </div>
                                <TypeChip type={j.type} />
                                <p className="text-muted-foreground text-sm">
                                    {j.class}, {j.subject}. {j.teacher}
                                </p>
                                <p className="text-sm">{waiting ? `${j.copies} copies` : `${j.copies_printed} of ${j.copies} copies`}</p>
                                <div className="text-sm">
                                    <NeededBy date={j.needed_by} past={j.past_needed_by} />
                                </div>
                                {waiting && j.instructions && <p className="text-sm whitespace-pre-line">{j.instructions}</p>}
                                {!waiting && (
                                    <p className="text-sm">
                                        Printed by {j.printed_by}, {j.printed_at}. Batch {j.batch}
                                        {j.print_count > 1 && `. Printed ${j.print_count} times`}
                                    </p>
                                )}
                            </div>
                        )}
                        empty={
                            waiting
                                ? { title: 'Nothing to print', description: 'Approved exam papers and worksheets appear here.' }
                                : { title: 'Nothing printed yet', description: 'Jobs you mark as printed appear here.' }
                        }
                    />
                </ListCard>

                <ConfirmDialog
                    open={marking.length > 0}
                    onOpenChange={(open) => !open && setMarking([])}
                    title={marking.length === 1 ? `Mark ${marking[0].job.title} as printed?` : `Mark ${marking.length} jobs as printed?`}
                    description="Enter how many copies you printed. This cannot be undone."
                    confirmLabel="Mark printed"
                    confirmDisabled={marking.some((m) => !valid(m.copies))}
                    onConfirm={() =>
                        send('post', '/exams/print', { items: marking.map((m) => ({ uuid: m.job.uuid, copies_printed: Number(m.copies) })) }, () =>
                            setSelected([]),
                        )
                    }
                >
                    <div className="max-h-64 space-y-3 overflow-y-auto p-1">
                        {marking.map((m, i) => (
                            <TextField
                                key={m.job.uuid}
                                id={`copies_${i}`}
                                label={`Copies printed: ${m.job.title}`}
                                type="number"
                                inputMode="numeric"
                                helper={`${m.job.copies} asked for.`}
                                value={m.copies}
                                onChange={(v) => setMarking((all) => all.map((x, n) => (n === i ? { ...x, copies: v } : x)))}
                            />
                        ))}
                    </div>
                </ConfirmDialog>

                <ConfirmDialog
                    open={editing !== null}
                    onOpenChange={(open) => !open && setEditing(null)}
                    title={`Change copies for ${editing?.job.title ?? ''}?`}
                    description="The number the coordinator is asked to print."
                    confirmLabel="Save copies"
                    confirmDisabled={!editing || !valid(editing.copies)}
                    onConfirm={() => send('put', `/exams/${editing!.job.uuid}/print-copies`, { copies_required: Number(editing!.copies) })}
                >
                    <TextField
                        id="copies_required"
                        label="Copies"
                        type="number"
                        inputMode="numeric"
                        helper={`1 to ${max_copies}.`}
                        value={editing?.copies ?? ''}
                        onChange={(v) => setEditing((e) => (e ? { ...e, copies: v } : e))}
                    />
                </ConfirmDialog>

                <ConfirmDialog
                    open={reprinting !== null}
                    onOpenChange={(open) => !open && setReprinting(null)}
                    title={`Reprint ${reprinting?.title ?? ''}?`}
                    description="This records one more print run of this job."
                    confirmLabel="Record reprint"
                    onConfirm={() => send('post', `/exams/${reprinting!.uuid}/reprint`, {})}
                />
            </div>
        </AppLayout>
    );
}
