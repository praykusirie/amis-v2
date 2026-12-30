import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { FormField } from '@/components/form/form-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { PlanningText } from '@/components/planning-text';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BookOpen, CalendarPlus, CheckCircle2, Clock, Copy, FilePen, Pencil, Send, Undo2, Upload } from 'lucide-react';
import { useState } from 'react';

type Status = 'draft' | 'submitted' | 'approved' | 'rejected';

interface Row {
    id: number;
    week_no: number;
    day_no: number;
    week_start: string | null;
    week_end: string | null;
    row_type: 'teaching' | 'assessment' | 'break' | 'holiday';
    topic: string | null;
    subtopic: string | null;
    objective: string | null;
    activities: string | null;
    resources: string | null;
    assessment_notes: string | null;
    reflection: string | null;
    status: Status;
    decision_note: string | null;
    version: number;
    closure: string | null;
    mine: boolean;
    lessons: number;
}

interface Props {
    year: string;
    class: { id: number; name: string; section: string };
    subject: { id: number; name: string };
    terms: { id: number; name: string }[];
    term: { id: number; name: string; start: string; end: string };
    daily: boolean;
    can_write: boolean;
    can_decide: boolean;
    copy_sources: { id: number; name: string }[];
    rows: Row[];
}

const DAYS = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
const TYPES = { teaching: 'Teaching', assessment: 'Assessment', break: 'Break', holiday: 'No school' } as const;
const PILL = {
    draft: { variant: 'inactive', label: 'Draft' },
    submitted: { variant: 'pending', label: 'Awaiting approval' },
    approved: { variant: 'success', label: 'Approved' },
    rejected: { variant: 'warning', label: 'Returned' },
} as const;

const range = (r: Row) => (r.week_start ? (r.week_end && r.week_end !== r.week_start ? `${r.week_start} to ${r.week_end}` : r.week_start) : '');

export default function Scheme(props: Props) {
    const { class: cls, subject, term, daily, can_write, can_decide, rows } = props;
    const errors = usePage().props.errors as Record<string, string>;
    const [editing, setEditing] = useState<Row | null>(null);
    const [deciding, setDeciding] = useState<null | { kind: 'approve' | 'reject' | 'reopen'; row?: Row }>(null);
    const [note, setNote] = useState('');
    const [copying, setCopying] = useState(false);
    const [from, setFrom] = useState('');

    const counted = rows.filter((r) => r.row_type === 'teaching' || r.row_type === 'assessment');
    const n = (s: Status) => counted.filter((r) => r.status === s).length;
    const base = `/planning/schemes/${cls.id}/${subject.id}`;
    const post = (path: string, data: Record<string, unknown> = {}, done?: () => void) =>
        router.post(`${base}/${path}`, { term_id: term.id, ...data }, { preserveScroll: true, onSuccess: done });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Schemes of work', href: `/planning?term=${term.id}` },
        { title: `${cls.name}, ${subject.name}`, href: '#' },
    ];

    const weekCell = (r: Row) => (
        <div>
            <p className="font-medium">Week {r.week_no}</p>
            <p className="text-muted-foreground text-xs">{range(r)}</p>
            {r.row_type !== 'teaching' && <p className="text-muted-foreground text-xs">{TYPES[r.row_type]}</p>}
        </div>
    );
    const text = (key: keyof Row) => (r: Row) => <PlanningText value={r[key] as string | null} />;
    const columns: Column<Row>[] = daily
        ? [
              { id: 'week', header: 'Week', cell: weekCell },
              { id: 'day', header: 'Day', cell: (r) => DAYS[r.day_no] },
              { id: 'topic', header: 'Topic', cell: (r) => <PlanningText value={r.topic} /> },
              { id: 'subtopic', header: 'Subtopic', cell: text('subtopic') },
              { id: 'objective', header: 'Lesson Objectives', cell: text('objective') },
              { id: 'resources', header: 'Resources/Materials', cell: text('resources') },
              { id: 'activities', header: 'Activities (CW / HW / Project)', cell: text('activities') },
              { id: 'assessment_notes', header: 'Assessment Notes', cell: text('assessment_notes') },
              { id: 'reflection', header: 'Remarks', cell: text('reflection') },
              { id: 'status', header: 'Status', cell: (r) => <Status row={r} /> },
          ]
        : [
              { id: 'week', header: 'Week/Date', cell: weekCell },
              { id: 'topic', header: 'Topic/Unit', cell: (r) => <PlanningText value={r.topic} /> },
              { id: 'objective', header: 'Objective', cell: text('objective') },
              { id: 'activities', header: 'Activities', cell: text('activities') },
              { id: 'resources', header: 'Resources/Reference', cell: text('resources') },
              { id: 'reflection', header: 'Remarks/Reflection', cell: text('reflection') },
              { id: 'status', header: 'Status', cell: (r) => <Status row={r} /> },
          ];

    const actions = (r: Row) => {
        const list = [];
        if (r.row_type === 'teaching') list.push({ label: `Lesson plans (${r.lessons})`, icon: BookOpen, href: `/planning/rows/${r.id}/lessons` });
        if (can_write) list.push({ label: 'Edit row', icon: Pencil, onSelect: () => setEditing(r), primary: true });
        if (can_decide && r.status === 'submitted' && !r.mine) {
            list.push({ label: 'Approve', icon: CheckCircle2, onSelect: () => post('approve', { row_id: r.id }) });
            list.push({ label: 'Return with a note', icon: Undo2, onSelect: () => setDeciding({ kind: 'reject', row: r }) });
        }
        if (can_decide && (r.status === 'submitted' || r.status === 'approved')) {
            list.push({ label: 'Send back to draft', icon: FilePen, onSelect: () => setDeciding({ kind: 'reopen', row: r }) });
        }
        return <IconRowActions label={`Week ${r.week_no}`} actions={list} />;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${cls.name} ${subject.name} scheme of work`} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={`${cls.name}, ${subject.name}`}
                    description={`Scheme of work, ${term.name} ${props.year} (${term.start} to ${term.end}). Dates are free: edit them to match your timetable.`}
                    action={
                        <Select value={String(term.id)} onValueChange={(v) => router.get(base, { term: v })}>
                            <SelectTrigger className="w-40" aria-label="Term">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {props.terms.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Drafts" value={n('draft')} icon={FilePen} tone="info" />
                    <StatCard label="Awaiting approval" value={n('submitted')} icon={Clock} tone="warning" />
                    <StatCard label="Approved" value={n('approved')} icon={CheckCircle2} tone="success" />
                    <StatCard label="Returned" value={n('rejected')} icon={Undo2} tone="brand" />
                </div>

                {(errors.version || errors.note || errors.from_term_id) && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {errors.version ?? errors.note ?? errors.from_term_id}
                    </p>
                )}

                <ListCard
                    toolbar={
                        <div className="flex flex-wrap gap-2">
                            {can_write && (
                                <Button variant="outline" className="max-md:h-11" onClick={() => post('setup')}>
                                    <CalendarPlus aria-hidden /> Set up this term
                                </Button>
                            )}
                            {can_write && (
                                <Button
                                    variant="outline"
                                    className="max-md:h-11"
                                    onClick={() => post('submit')}
                                    disabled={n('draft') + n('rejected') === 0}
                                >
                                    <Send aria-hidden /> Submit weeks
                                </Button>
                            )}
                            {can_write && (
                                <Button variant="outline" className="max-md:h-11" asChild>
                                    <Link href={`/planning/import?class=${cls.id}&subject=${subject.id}&term=${term.id}`}>
                                        <Upload aria-hidden /> Upload existing scheme
                                    </Link>
                                </Button>
                            )}
                            {can_write && props.copy_sources.length > 0 && (
                                <Button variant="outline" className="max-md:h-11" onClick={() => setCopying(true)}>
                                    <Copy aria-hidden /> Copy from a previous term
                                </Button>
                            )}
                            {can_decide && (
                                <Button className="max-md:h-11" onClick={() => setDeciding({ kind: 'approve' })} disabled={n('submitted') === 0}>
                                    <CheckCircle2 aria-hidden /> Approve all submitted
                                </Button>
                            )}
                        </div>
                    }
                >
                    <DataTable
                        flush
                        caption="Scheme of work"
                        columns={columns}
                        rows={rows}
                        getRowKey={(r) => r.id}
                        actions={actions}
                        noun="rows"
                        mobileCard={(r) => (
                            <div className="space-y-2">
                                {weekCell(r)}
                                <PlanningText value={r.topic} />
                                <Status row={r} />
                            </div>
                        )}
                        empty={{
                            title: 'Nothing planned yet',
                            description: can_write
                                ? 'Choose "Set up this term" to create the weeks from the term dates.'
                                : 'No rows have been set up for this term.',
                        }}
                    />
                </ListCard>
            </div>

            {editing && <EditSheet key={editing.id} row={editing} daily={daily} onClose={() => setEditing(null)} />}

            <ConfirmDialog
                open={deciding?.kind === 'approve'}
                onOpenChange={(o) => !o && setDeciding(null)}
                title="Approve all submitted rows?"
                description="Rows you wrote or last edited yourself are left for someone else to approve."
                confirmLabel="Approve"
                onConfirm={() => post('approve')}
            />
            <ConfirmDialog
                open={deciding?.kind === 'reject' || deciding?.kind === 'reopen'}
                onOpenChange={(o) => {
                    if (!o) {
                        setDeciding(null);
                        setNote('');
                    }
                }}
                title={deciding?.kind === 'reject' ? 'Return this row with a note?' : 'Send this row back to draft?'}
                description="The teacher sees your note. It needs at least 10 characters."
                confirmLabel={deciding?.kind === 'reject' ? 'Return row' : 'Send back'}
                confirmDisabled={note.trim().length < 10}
                onConfirm={() => {
                    if (!deciding?.row) return;
                    if (deciding.kind === 'reject') post('reject', { row_id: deciding.row.id, note });
                    else router.post(`/planning/rows/${deciding.row.id}/reopen`, { note }, { preserveScroll: true });
                    setNote('');
                }}
            >
                <FormField id="decision-note" label="Note" required error={errors.note}>
                    {(control) => <Textarea {...control} rows={3} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />}
                </FormField>
            </ConfirmDialog>
            <ConfirmDialog
                open={copying}
                onOpenChange={setCopying}
                title="Copy from a previous term?"
                description="Text is copied into new drafts. Status, dates, approvals and notes are never copied, and rows you already wrote are kept."
                confirmLabel="Copy as drafts"
                confirmDisabled={from === ''}
                onConfirm={() => post('copy', { from_term_id: Number(from) })}
            >
                <FormField id="copy-from" label="Copy from">
                    {(control) => (
                        <Select value={from} onValueChange={setFrom}>
                            <SelectTrigger id={control.id} aria-label="Term to copy from">
                                <SelectValue placeholder="Choose a term" />
                            </SelectTrigger>
                            <SelectContent>
                                {props.copy_sources.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </FormField>
            </ConfirmDialog>
        </AppLayout>
    );
}

function Status({ row }: { row: Row }) {
    return (
        <div className="space-y-1">
            <StatusPill variant={PILL[row.status].variant}>{PILL[row.status].label}</StatusPill>
            {row.status === 'rejected' && row.decision_note && <p className="text-muted-foreground max-w-48 text-xs">{row.decision_note}</p>}
            {row.closure && <p className="text-muted-foreground text-xs">Closure overlaps: {row.closure}</p>}
        </div>
    );
}

function EditSheet({ row, daily, onClose }: { row: Row; daily: boolean; onClose: () => void }) {
    const form = useForm({
        version: row.version,
        row_type: row.row_type,
        week_start: row.week_start ?? '',
        week_end: row.week_end ?? '',
        topic: row.topic ?? '',
        subtopic: row.subtopic ?? '',
        objective: row.objective ?? '',
        activities: row.activities ?? '',
        resources: row.resources ?? '',
        assessment_notes: row.assessment_notes ?? '',
        reflection: row.reflection ?? '',
    });
    const { data, setData, errors } = form;
    const area = (key: 'objective' | 'activities' | 'resources' | 'assessment_notes' | 'reflection', label: string) => (
        <FormField id={key} label={label} helper="Start a line with * or - for a bullet. Up to 4000 characters." error={errors[key]}>
            {(c) => <Textarea {...c} rows={4} maxLength={4000} value={data[key]} onChange={(e) => setData(key, e.target.value)} />}
        </FormField>
    );

    return (
        <Sheet open onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>
                        Week {row.week_no}
                        {daily ? `, ${DAYS[row.day_no]}` : ''}
                    </SheetTitle>
                    <SheetDescription>
                        {row.status === 'approved' || row.status === 'submitted'
                            ? 'Saving a change sends this row back to draft for approval again.'
                            : 'Save as often as you like.'}
                    </SheetDescription>
                </SheetHeader>
                <form
                    className="space-y-4 px-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/planning/rows/${row.id}`, { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    {errors.version && (
                        <p role="alert" className="text-destructive text-sm">
                            {errors.version}
                        </p>
                    )}
                    <FormField id="row_type" label="Row type" error={errors.row_type}>
                        {(c) => (
                            <Select value={data.row_type} onValueChange={(v) => setData('row_type', v as Row['row_type'])}>
                                <SelectTrigger id={c.id}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(TYPES).map(([k, v]) => (
                                        <SelectItem key={k} value={k}>
                                            {v}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                    </FormField>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="week_start" label="From" error={errors.week_start}>
                            {(c) => <Input {...c} type="date" value={data.week_start} onChange={(e) => setData('week_start', e.target.value)} />}
                        </FormField>
                        <FormField id="week_end" label="To" error={errors.week_end}>
                            {(c) => <Input {...c} type="date" value={data.week_end} onChange={(e) => setData('week_end', e.target.value)} />}
                        </FormField>
                    </div>
                    <FormField id="topic" label={daily ? 'Topic' : 'Topic/Unit'} error={errors.topic}>
                        {(c) => <Input {...c} maxLength={255} value={data.topic} onChange={(e) => setData('topic', e.target.value)} />}
                    </FormField>
                    {daily && (
                        <FormField id="subtopic" label="Subtopic" error={errors.subtopic}>
                            {(c) => <Input {...c} maxLength={255} value={data.subtopic} onChange={(e) => setData('subtopic', e.target.value)} />}
                        </FormField>
                    )}
                    {area('objective', daily ? 'Lesson Objectives' : 'Objective')}
                    {area('activities', daily ? 'Activities (CW / HW / Project)' : 'Activities')}
                    {area('resources', daily ? 'Resources/Materials' : 'Resources/Reference')}
                    {daily && area('assessment_notes', 'Assessment Notes')}
                    {area('reflection', daily ? 'Remarks' : 'Remarks/Reflection')}
                    <SheetFooter className="px-0">
                        <Button type="submit" loading={form.processing} loadingText="Saving…" className="max-md:h-11">
                            Save row
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
