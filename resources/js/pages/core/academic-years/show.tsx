import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions, type RowAction } from '@/components/data-table/row-actions';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/dates';
import { LEVEL_LABEL } from '@/lib/labels';
import { type AcademicYear, type BreadcrumbItem, type LevelTerm, type Term } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarX, CircleCheck, Layers, Lock, OctagonX } from 'lucide-react';
import { useState } from 'react';
import { LevelTermDialog, PERIODS } from './level-term-dialog';

type TermWithLevels = Term & { level_terms: LevelTerm[] };

interface Props {
    academicYear: AcademicYear & { terms: TermWithLevels[] };
    /** Edit the year and set it as current. */
    canManage: boolean;
}

type Pending = { kind: 'year' } | { kind: 'term' | 'close' | 'reopen' | 'close-window'; term: Term; levelTerm: LevelTerm };
type Editing = { kind: 'window' | 'period'; term: Term; levelTerm: LevelTerm };

const dateRange = (from: string, to: string) => `${formatDate(from)} to ${formatDate(to)}`;

function LockedPill() {
    return (
        <span className="bg-muted text-muted-foreground inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium whitespace-nowrap">
            <Lock className="size-3.5" aria-hidden /> Locked
        </span>
    );
}

const statusPill = (lt: LevelTerm) =>
    lt.status === 'open' ? <StatusPill variant="success">Open</StatusPill> : <StatusPill variant="inactive">Closed</StatusPill>;

const editWindow = (lt: LevelTerm) => (lt.edit_window_open ? `Open until ${formatDateTime(lt.unlock_until)}` : '—');

/** Only primary has assessment periods; nothing set means Monthly. */
const periodLabel = (lt: LevelTerm) => (lt.level === 'primary' ? PERIODS.find((p) => p.value === (lt.current_assessment ?? 'monthly'))?.label : '—');

const COLUMNS: Column<LevelTerm>[] = [
    { id: 'level', header: 'Level', cell: (lt) => LEVEL_LABEL[lt.level] },
    { id: 'status', header: 'Status', cell: statusPill },
    { id: 'locked', header: 'Locked', cell: (lt) => (lt.is_locked ? <LockedPill /> : '—') },
    { id: 'released', header: 'Results', cell: (lt) => (lt.results_released ? <StatusPill variant="success">Results released</StatusPill> : '—') },
    { id: 'window', header: 'Edit window', cell: editWindow },
    { id: 'period', header: 'Assessment period', cell: periodLabel },
    { id: 'current', header: 'Current term', cell: (lt) => (lt.is_current ? <StatusPill variant="active">Current</StatusPill> : '—') },
];

function mobileCard(lt: LevelTerm) {
    return (
        <div className="space-y-2 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <p className="font-medium">{LEVEL_LABEL[lt.level]}</p>
                {statusPill(lt)}
                {lt.is_locked && <LockedPill />}
                {lt.results_released && <StatusPill variant="success">Results released</StatusPill>}
                {lt.is_current && <StatusPill variant="active">Current</StatusPill>}
            </div>
            <p className="text-muted-foreground">Edit window: {editWindow(lt)}</p>
            {lt.level === 'primary' && <p className="text-muted-foreground">Assessment period: {periodLabel(lt)}</p>}
        </div>
    );
}

function post(url: string): Promise<void> {
    return new Promise((resolve) => router.post(url, {}, { preserveScroll: true, onFinish: () => resolve() }));
}

export default function AcademicYearShow({ academicYear, canManage }: Props) {
    const [pending, setPending] = useState<Pending | null>(null);
    const [editing, setEditing] = useState<Editing | null>(null);
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };
    const problem = errors.year ?? errors.level_term;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Academic years', href: '/academic-years' },
        { title: academicYear.year_label, href: `/academic-years/${academicYear.id}` },
    ];

    const actions = (
        <div className="flex flex-wrap items-center gap-2">
            {academicYear.is_current && <StatusPill variant="active">Current</StatusPill>}
            {canManage && !academicYear.is_current && (
                <Button onClick={() => setPending({ kind: 'year' })} className="max-md:h-11">
                    Set as current
                </Button>
            )}
            {canManage && (
                <Button asChild variant="outline" className="max-md:h-11">
                    <Link href={`/academic-years/${academicYear.id}/edit`}>Edit</Link>
                </Button>
            )}
        </div>
    );

    const rowName = (p: { term: Term; levelTerm: LevelTerm }) => `${LEVEL_LABEL[p.levelTerm.level]}, ${p.term.name}`;

    function rowActions(term: Term, lt: LevelTerm): RowAction[] {
        const ask = (kind: 'term' | 'close' | 'reopen' | 'close-window') => () => setPending({ kind, term, levelTerm: lt });
        const edit = (kind: Editing['kind']) => () => setEditing({ kind, term, levelTerm: lt });

        return [
            ...(lt.can_switch && !lt.is_current ? [{ label: 'Set current', onSelect: ask('term') }] : []),
            ...(lt.can_reopen ? [{ label: 'Reopen term', onSelect: ask('reopen') }] : []),
            ...(lt.can_window ? [{ label: lt.edit_window_open ? 'Change edit window' : 'Open edit window', onSelect: edit('window') }] : []),
            ...(lt.can_window && lt.edit_window_open ? [{ label: 'Close edit window', onSelect: ask('close-window') }] : []),
            ...(lt.can_set_period ? [{ label: 'Set assessment period', onSelect: edit('period') }] : []),
            ...(lt.can_switch && lt.status === 'open' ? [{ label: 'Close term', onSelect: ask('close'), destructive: true }] : []),
        ];
    }

    function confirmation(p: Pending) {
        if (p.kind === 'year') {
            return {
                title: `Make ${academicYear.year_label} the current year?`,
                description: `Everyone will see ${academicYear.year_label} as the current academic year, and each level moves to its first term.`,
                confirmLabel: 'Set as current year',
                run: () => post(`/academic-years/${academicYear.id}/set-current`),
            };
        }
        const url = (action: string) => () => post(`/level-terms/${p.levelTerm.id}/${action}`);
        switch (p.kind) {
            case 'term':
                return {
                    title: `Make ${p.term.name} current for ${LEVEL_LABEL[p.levelTerm.level]}?`,
                    description: `Teachers will see ${p.term.name} as current for ${LEVEL_LABEL[p.levelTerm.level]}. The previous term closes and is locked.`,
                    confirmLabel: `Set ${p.term.name} current`,
                    run: url('switch-current'),
                };
            case 'close':
                return {
                    title: `Close ${rowName(p)}?`,
                    description: 'Mark entry stops for this term, and any edit window ends.',
                    confirmLabel: 'Close term',
                    run: url('close'),
                };
            case 'reopen':
                return {
                    title: `Reopen ${rowName(p)}?`,
                    description: 'Staff can enter marks for this term again until it is closed.',
                    confirmLabel: 'Reopen term',
                    run: url('open'),
                };
            case 'close-window':
                return {
                    title: `Close the edit window for ${rowName(p)}?`,
                    description: 'Mark entry stops for this term straight away.',
                    confirmLabel: 'Close window',
                    run: url('close-edit-window'),
                };
        }
    }

    const confirm = pending ? confirmation(pending) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={academicYear.year_label} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={academicYear.year_label}
                    description={dateRange(academicYear.start_date, academicYear.end_date)}
                    action={actions}
                />

                {problem && (
                    <Alert variant="destructive" className="mb-6">
                        <OctagonX className="size-4" aria-hidden />
                        <AlertDescription>{problem}</AlertDescription>
                    </Alert>
                )}

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <StatCard label="Terms" value={academicYear.terms.length} icon={Layers} tone="brand" hint="In this academic year" />
                    <StatCard
                        label="Status"
                        value={academicYear.is_current ? 'Current' : 'Past'}
                        icon={CircleCheck}
                        tone={academicYear.is_current ? 'success' : 'warning'}
                        hint={academicYear.is_current ? 'The year everyone works in' : 'Kept for history'}
                    />
                </div>

                <div className="space-y-6">
                    {academicYear.terms.length === 0 ? (
                        <EmptyState
                            icon={CalendarX}
                            title="No terms yet"
                            description="Terms are created when the year is set up."
                            action={
                                canManage ? (
                                    <Button asChild variant="outline">
                                        <Link href={`/academic-years/${academicYear.id}/edit`}>Edit this year</Link>
                                    </Button>
                                ) : undefined
                            }
                        />
                    ) : (
                        academicYear.terms.map((term) => (
                            <Card key={term.id}>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        {term.name}
                                        <span className="text-muted-foreground ml-2 text-sm font-normal">
                                            {dateRange(term.start_date, term.end_date)}
                                        </span>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <DataTable
                                        caption={`${term.name} levels`}
                                        columns={COLUMNS}
                                        rows={term.level_terms ?? []}
                                        getRowKey={(lt) => lt.id}
                                        mobileCard={mobileCard}
                                        actions={(lt) => <RowActions label={rowName({ term, levelTerm: lt })} actions={rowActions(term, lt)} />}
                                        empty={{
                                            title: 'No levels set up for this term',
                                            description: 'Levels appear here once the term is set up.',
                                        }}
                                    />
                                </CardContent>
                            </Card>
                        ))
                    )}
                </div>
            </div>

            {editing && (
                <LevelTermDialog
                    kind={editing.kind}
                    levelTermId={editing.levelTerm.id}
                    name={rowName(editing)}
                    period={editing.levelTerm.current_assessment ?? 'monthly'}
                    onClose={() => setEditing(null)}
                />
            )}

            {confirm && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setPending(null)}
                    title={confirm.title}
                    description={confirm.description}
                    confirmLabel={confirm.confirmLabel}
                    cancelLabel="Not now"
                    onConfirm={confirm.run}
                />
            )}
        </AppLayout>
    );
}
