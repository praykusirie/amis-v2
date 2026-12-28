import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions, type RowAction } from '@/components/data-table/row-actions';
import { FormActions } from '@/components/form/form-actions';
import { SelectField } from '@/components/form/select-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/dates';
import { type BreadcrumbItem } from '@/types';
import { type AssessmentScheme, type EntryKind, type TermSchemeRow } from '@/types/assessment';
import { Head, useForm } from '@inertiajs/react';
import { CircleCheck, Info, Layers, Lock, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Props {
    rows: TermSchemeRow[];
    schemes: AssessmentScheme[];
    note: { action: 'created' | 'moved'; count: number; at: string | null } | null;
}

type Editing = { row: TermSchemeRow; mode: 'term' | 'default' };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Term schemes', href: '/assessment/term-schemes' }];

const kinds: Record<EntryKind, string> = { numeric: 'Marks', cpa: 'Music, Art and PE ratings', skill: 'Skill ratings' };

const states: Record<TermSchemeRow['state'], { variant: StatusVariant; label: string }> = {
    locked: { variant: 'inactive', label: 'Locked: marks entered' },
    open: { variant: 'active', label: 'Can change' },
    unpinned: { variant: 'pending', label: 'From default, not yet fixed for the term' },
    no_default: { variant: 'warning', label: 'No default scheme' },
    no_term: { variant: 'warning', label: 'No current term' },
};

const fits = (scheme: AssessmentScheme, row: TermSchemeRow) =>
    scheme.section_id === row.section_id && (scheme.result_type === 'ratings_only') === (row.kind !== 'numeric');

function ChangeDialog({ editing, schemes, onClose }: { editing: Editing; schemes: AssessmentScheme[]; onClose: () => void }) {
    const { row, mode } = editing;
    const form = useForm({
        level_term_id: row.level_term_id,
        year_group_id: row.year_group_id,
        entry_kind: row.kind,
        scheme_version_id: String(row.scheme_version_id ?? ''),
        assessment_scheme_id: String(row.default_scheme_id ?? ''),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const fitting = schemes.filter((s) => fits(s, row));
    const forTerm = mode === 'term';

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {forTerm ? 'Change the scheme for' : 'Default scheme for'} {row.year_group}
                    </DialogTitle>
                    <DialogDescription>
                        {forTerm
                            ? `${kinds[row.kind]}, ${row.term}. Use this only for an exception. A new scheme version will not move it afterwards.`
                            : `${kinds[row.kind]}. Used for terms set up from now on. Links already made stay as they are.`}
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(forTerm ? '/assessment/term-schemes' : '/assessment/term-schemes/defaults', {
                            preserveScroll: true,
                            onSuccess: onClose,
                        });
                    }}
                >
                    {forTerm ? (
                        <SelectField
                            id="scheme_version_id"
                            label="Scheme"
                            required
                            placeholder="Select scheme"
                            value={form.data.scheme_version_id}
                            onChange={(v) => form.setData('scheme_version_id', v)}
                            options={fitting.flatMap((s) =>
                                (s.versions ?? []).map((v) => ({ value: String(v.id), label: `${s.name}, version ${v.version}` })),
                            )}
                            error={errors.scheme_version_id ?? errors.level_term_id}
                        />
                    ) : (
                        <SelectField
                            id="assessment_scheme_id"
                            label="Scheme"
                            required
                            placeholder="Select scheme"
                            value={form.data.assessment_scheme_id}
                            onChange={(v) => form.setData('assessment_scheme_id', v)}
                            options={fitting.map((s) => ({ value: String(s.id), label: s.name }))}
                            error={errors.assessment_scheme_id}
                        />
                    )}
                    <FormActions processing={form.processing} submitLabel="Save" processingLabel="Saving…" />
                </form>
            </DialogContent>
        </Dialog>
    );
}

const NEEDS_ATTENTION: TermSchemeRow['state'][] = ['unpinned', 'no_default', 'no_term'];

export default function TermSchemesIndex({ rows: allRows, schemes, note }: Props) {
    const [editing, setEditing] = useState<Editing | null>(null);
    const [view, setView] = useState('all');
    const open = allRows.filter((r) => r.state === 'open').length;
    const locked = allRows.filter((r) => r.state === 'locked').length;
    const attention = allRows.filter((r) => NEEDS_ATTENTION.includes(r.state)).length;
    const rows = view === 'all' ? allRows : allRows.filter((r) => (view === 'attention' ? NEEDS_ATTENTION.includes(r.state) : r.state === view));

    const actions = (row: TermSchemeRow): RowAction[] => [
        ...(row.can_change ? [{ label: 'Change', onSelect: () => setEditing({ row, mode: 'term' }) }] : []),
        { label: 'Default', onSelect: () => setEditing({ row, mode: 'default' }) },
    ];
    const status = (row: TermSchemeRow) => (
        <div className="space-y-1">
            <StatusPill variant={states[row.state].variant}>{states[row.state].label}</StatusPill>
            {row.default_scheme_id === null && (
                <p className="text-muted-foreground text-sm whitespace-normal">
                    No default yet. Press Default to choose one, or ask an admin to run setup.
                </p>
            )}
        </div>
    );
    const label = (row: TermSchemeRow) => `${row.year_group}, ${kinds[row.kind]}`;

    const columns: Column<TermSchemeRow>[] = [
        { id: 'group', header: 'Year group', cell: (r) => <span className="font-medium">{r.year_group}</span> },
        { id: 'kind', header: 'Type', cell: (r) => kinds[r.kind] },
        { id: 'term', header: 'Term', cell: (r) => r.term ?? '—' },
        { id: 'scheme', header: 'Scheme', cell: (r) => r.scheme ?? '—' },
        { id: 'status', header: 'Status', cell: status },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Term schemes" />
            <div className="space-y-6 px-4 py-6 sm:px-6">
                <PageHeader
                    title="Term schemes"
                    description="The scheme each year group uses this term. Links are made automatically from each year group's default."
                />

                {note && (
                    <Alert>
                        <Info aria-hidden />
                        <AlertTitle>
                            {note.count} {note.count === 1 ? 'link was' : 'links were'}{' '}
                            {note.action === 'created' ? 'created automatically' : 'moved to a new scheme version'}
                        </AlertTitle>
                        <AlertDescription>{formatDateTime(note.at)}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Links this term" value={allRows.length} icon={Layers} tone="brand" hint="One per year group and type" />
                    <StatCard label="Can change" value={open} icon={CircleCheck} tone="success" hint="No marks entered yet" />
                    <StatCard label="Locked" value={locked} icon={Lock} tone="info" hint="Marks already entered" />
                    <StatCard label="Needs attention" value={attention} icon={TriangleAlert} tone="warning" hint="No default or not fixed yet" />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Status"
                            value={view}
                            onChange={setView}
                            chips={[
                                { key: 'all', label: 'All', count: allRows.length },
                                { key: 'open', label: 'Can change', count: open },
                                { key: 'locked', label: 'Locked', count: locked },
                                { key: 'attention', label: 'Needs attention', count: attention },
                            ]}
                        />
                    }
                    footer={
                        <span role="status">
                            Showing {rows.length} of {allRows.length} links
                        </span>
                    }
                >
                    <DataTable
                        flush
                        caption="Scheme in force for each year group"
                        columns={columns}
                        rows={rows}
                        getRowKey={(r) => `${r.year_group_id}:${r.kind}`}
                        actions={(r) => <RowActions label={label(r)} actions={actions(r)} />}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">{label(r)}</p>
                                <p className="text-muted-foreground text-sm">
                                    {r.scheme ?? 'No scheme'} · {r.term ?? 'No current term'}
                                </p>
                                {status(r)}
                            </div>
                        )}
                        empty={{ title: 'No year groups', description: 'Add year groups under Academic setup, then run the school seed data.' }}
                    />
                </ListCard>
            </div>
            {editing && <ChangeDialog editing={editing} schemes={schemes} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}
