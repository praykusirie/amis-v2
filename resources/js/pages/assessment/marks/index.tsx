import { indicators } from '@/components/assessment/cell-indicators';
import { GridDensityToggle } from '@/components/assessment/grid-density-toggle';
import { GridSummaryBar } from '@/components/assessment/grid-summary-bar';
import { GridViewChips } from '@/components/assessment/grid-view-chips';
import { JumpToPupil } from '@/components/assessment/jump-to-pupil';
import { RowProgress } from '@/components/assessment/row-progress';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { SelectField } from '@/components/form/select-field';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useGridView } from '@/hooks/use-grid-view';
import { useOwnVisit } from '@/hooks/use-own-visit';
import { useTableFits } from '@/hooks/use-table-fits';
import AppLayout from '@/layouts/app-layout';
import { downloadCsv } from '@/lib/csv';
import { formatDateTime } from '@/lib/dates';
import { useGridDensity } from '@/lib/grid-density';
import { horizontalMove } from '@/lib/grid-keys';
import { completion, isRowComplete } from '@/lib/grid-progress';
import { postMarks, type MarksResponse } from '@/lib/marks-api';
import { cellKey, cellsToSend, gridReducer, hasUnsaved, initGrid, pendingKeys, type GridState, type ServerCell } from '@/lib/marks-grid';
import { gridHeaderClass, tableBoxClass } from '@/lib/table-fit';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type MarkResult, type MarksPageProps } from '@/types/assessment';
import { Head } from '@inertiajs/react';
import { CircleAlert, Download, Lock, MoreHorizontal } from 'lucide-react';
import { useEffect, useReducer, useRef, useState, type CSSProperties, type KeyboardEvent } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Marks entry', href: '/assessment/marks' }];

/** The most cells one request carries; the server refuses more. */
const CHUNK = 500;

const emptyTitle: Record<string, string> = {
    no_selection: 'Choose a class and a subject',
    no_students: 'No students to enter marks for',
    no_scheme: 'No scheme for this class yet',
    no_term: 'No term yet',
};

export default function MarksIndex(props: MarksPageProps) {
    const { terms, term, classes, classes_note, grid, selection } = props;
    const { loading, get } = useOwnVisit();
    // Phones: once a grid is showing, class, subject and term fold into one line with a Change button.
    const [changing, setChanging] = useState(false);
    const go = (query: Record<string, string | number | null | undefined>) => {
        setChanging(false);

        return get('/assessment/marks', Object.fromEntries(Object.entries(query).filter(([, v]) => v !== null && v !== undefined && v !== '')), {
            preserveScroll: true,
        });
    };

    const chosenClass = classes.find((c) => c.id === selection.class_id);
    const subjects = chosenClass?.subjects ?? [];
    const folded = grid.state === 'ready' && term !== null && !changing && !classes_note;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Marks entry" />
            <div className="p-4 md:p-6">
                <PageHeader title="Marks entry" description="Type a mark and move on. It saves by itself." />

                {classes_note && <EmptyState title="No classes to choose from" description={classes_note} />}

                {folded && (
                    <div className="bg-card mb-3 flex items-center gap-2 rounded-xl border py-2 pr-2 pl-3 md:hidden">
                        <p className="min-w-0 flex-1 truncate text-sm">
                            <strong className="font-semibold">{chosenClass?.name}</strong>
                            {' · '}
                            {subjects.find((x) => x.id === selection.subject_id)?.name}
                            {' · '}
                            {terms.find((t) => t.id === term?.id)?.name}
                        </p>
                        <Button variant="outline" className="h-11 shrink-0" onClick={() => setChanging(true)}>
                            Change
                        </Button>
                    </div>
                )}

                <div
                    className={`mb-4 grid gap-3 sm:grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] ${classes_note ? 'hidden' : ''} ${folded ? 'max-md:hidden' : ''}`}
                >
                    <SelectField
                        id="class_id"
                        label="Class"
                        value={String(selection.class_id ?? '')}
                        placeholder="Choose a class"
                        options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                        onChange={(v) => go({ class_id: v, term: term?.id })}
                    />
                    <SelectField
                        id="subject_id"
                        label="Subject"
                        value={String(selection.subject_id ?? '')}
                        placeholder="Choose a subject"
                        options={subjects.map((s) => ({ value: String(s.id), label: s.name }))}
                        onChange={(v) => go({ class_id: selection.class_id, subject_id: v, term: term?.id })}
                    />
                    <SelectField
                        id="term"
                        label="Term"
                        value={String(term?.id ?? '')}
                        placeholder="Choose a term"
                        options={terms.map((t) => ({ value: String(t.id), label: t.current ? `${t.name} (current)` : t.name }))}
                        onChange={(v) => go({ class_id: selection.class_id, subject_id: selection.subject_id, term: v })}
                    />
                </div>

                {classes_note ? null : loading ? (
                    <TableSkeleton
                        columns={['Student', ...(grid.columns.length > 0 ? grid.columns.map((c) => c.label) : ['Assessment'])]}
                        label="Loading marks"
                    />
                ) : grid.state === 'ready' && term ? (
                    <Sheet key={`${term.id}-${selection.class_id}-${selection.subject_id}`} props={props} />
                ) : (
                    <EmptyState title={emptyTitle[grid.state] ?? 'Nothing to show'} description={grid.message ?? undefined} />
                )}
            </div>
        </AppLayout>
    );
}

function Sheet({ props }: { props: MarksPageProps }) {
    const { grid, term, selection } = props;
    const columns = grid.columns;
    const [state, dispatch] = useReducer(gridReducer, undefined, (): GridState =>
        initGrid(
            grid.students.flatMap((s) =>
                columns.map((c) => ({
                    studentId: s.id,
                    componentId: c.id,
                    value: s.cells[c.id]?.value ?? null,
                    version: s.cells[c.id]?.version ?? 0,
                    absent: s.cells[c.id]?.absent ?? false,
                })),
            ),
            grid.editable,
        ),
    );
    const [results, setResults] = useState<Record<number, MarkResult>>(() => Object.fromEntries(grid.students.map((s) => [s.id, s.result])));
    const [note, setNote] = useState<{ kind: string; message: string } | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [confirm, setConfirm] = useState<'cell' | 'grid' | null>(null);
    const inputs = useRef<Record<string, HTMLInputElement | null>>({});
    const [boxRef, fits] = useTableFits();
    const { dialog } = useUnsavedChanges(hasUnsaved(state));
    const columnIds = columns.map((c) => c.id);
    const gv = useGridView(
        state.cells,
        grid.students.map((s) => s.id),
        columnIds,
    );
    const shown = grid.students.filter((s) => gv.shows(s.id));
    const [density, setDensity] = useGridDensity();

    const target = { level_term_id: term?.id, class_id: selection.class_id, subject_id: selection.subject_id };
    const merge = (data: MarksResponse) => setResults((r) => ({ ...r, ...Object.fromEntries(data.rows.map((row) => [row.student_id, row])) }));

    // One request at a time: edits made while it is on its way go out in the next one.
    useEffect(() => {
        const keys = pendingKeys(state).slice(0, CHUNK);
        if (keys.length === 0) {
            return;
        }
        dispatch({ type: 'sendStart', keys });
        void postMarks('marks', { ...target, cells: cellsToSend(state, keys) }).then((out) => {
            if (out.ok) {
                setNote(null);
                merge(out.data);
                dispatch({ type: 'sendResult', results: out.data.cells });
            } else if (out.kind === 'conflict') {
                dispatch({ type: 'sendResult', results: out.cells });
            } else {
                setNote({ kind: out.kind, message: out.message });
                dispatch({ type: 'sendFailed', kind: out.kind, message: out.message });
            }
        });
        // The effect reads the latest state itself; only a change of cells, request or lock should run it.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [state.cells, state.inFlight, state.locked]);

    async function clear(keys: string[]) {
        const cells = keys.map((k) => ({
            student_id: Number(k.split(':')[0]),
            component_id: Number(k.split(':')[1]),
            version: state.cells[k].version,
        }));
        dispatch({ type: 'sendStart', keys });
        const out = await postMarks('marks/clear', { ...target, cells });
        if (out.ok) {
            setNote(null);
            merge(out.data);
            dispatch({ type: 'cleared', results: out.data.cells });
        } else if (out.kind === 'conflict') {
            setNote({ kind: 'conflict', message: out.message });
            // All or nothing: the cells that did not conflict were not cleared, so they stop saving.
            dispatch({ type: 'clearFailed' });
            dispatch({ type: 'sendResult', results: out.cells.map((c: ServerCell) => ({ ...c, status: 'conflict' as const })) });
        } else if (out.kind === 'locked') {
            setNote({ kind: 'locked', message: out.message });
            dispatch({ type: 'sendFailed', kind: 'locked', message: out.message });
        } else {
            // "Try again" is for saves; a clear is started again by pressing Clear.
            setNote({ kind: 'refused', message: out.message });
            dispatch({ type: 'clearFailed' });
        }
    }

    function move(e: KeyboardEvent<HTMLInputElement>, row: number, col: number, key: string) {
        if (e.key === 'Escape') {
            e.preventDefault();
            dispatch({ type: 'revert', key });

            return;
        }
        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
            const input = e.currentTarget;
            const side = horizontalMove(e.key, input.selectionStart ?? 0, input.selectionEnd ?? 0, input.value.length, col, columns.length);
            if (side !== null) {
                e.preventDefault();
                dispatch({ type: 'commit', key });
                inputs.current[cellKey(shown[row].id, columns[side].id)]?.focus();
            }

            return;
        }
        if (e.key !== 'Enter' && e.key !== 'ArrowUp' && e.key !== 'ArrowDown') {
            return;
        }
        e.preventDefault();
        dispatch({ type: 'commit', key });
        const next = shown[row + (e.key === 'ArrowUp' ? -1 : 1)];
        if (next) {
            inputs.current[cellKey(next.id, columns[col].id)]?.focus();
        }
    }

    const readOnly = state.locked;
    const names = Object.fromEntries(grid.students.map((s) => [s.id, s.name]));
    const labels = Object.fromEntries(columns.map((c) => [c.id, c.label]));
    const attention = Object.entries(state.cells).filter(([, c]) => c.status === 'error' || c.status === 'conflict');
    const unsaved = hasUnsaved(state);
    const busy = state.inFlight !== null || unsaved;
    const canClearCell = selected !== null && state.cells[selected]?.stored !== null && !readOnly && !busy;
    const filled = Object.entries(state.cells)
        .filter(([, c]) => c.stored !== null)
        .map(([k]) => k);
    const selectedName = selected ? `${names[Number(selected.split(':')[0])]}, ${labels[Number(selected.split(':')[1])]}` : '';

    const totalCells = grid.students.length * columns.length;

    function jumpTo(studentId: number) {
        document.getElementById(`pupil-${studentId}`)?.scrollIntoView({ block: 'start' });
        inputs.current[cellKey(studentId, columns[0].id)]?.focus({ preventScroll: true });
    }
    const complete = (studentId: number) => isRowComplete(state.cells, studentId, columnIds);

    function exportClass() {
        downloadCsv(
            `marks-${(props.terms.find((t) => t.id === term?.id)?.name ?? 'term').replace(/\s+/g, '-').toLowerCase()}.csv`,
            ['Admission number', 'Student', ...columns.map((c) => c.label), ...grid.parts.map((p) => p.label), 'Average', 'Grade'],
            grid.students.map((s) => [
                s.admission_number,
                s.name,
                ...columns.map((c) => state.cells[cellKey(s.id, c.id)]?.stored ?? ''),
                ...grid.parts.map((p) => results[s.id]?.parts?.[p.key] ?? ''),
                results[s.id]?.final ?? '',
                results[s.id]?.grade ?? '',
            ]),
        );
    }

    return (
        <div className="space-y-4">
            {shown.length > 8 && (
                <JumpToPupil pupils={shown.map((s) => ({ id: s.id, name: s.name, admission_number: s.admission_number }))} onPick={jumpTo} />
            )}
            <div className="flex items-center gap-2">
                <div className="min-w-0 flex-1">
                    <GridSummaryBar
                        students={grid.students.length}
                        entered={filled.length}
                        total={totalCells}
                        noun="marks"
                        saving={state.inFlight !== null}
                        unsaved={unsaved}
                    />
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="outline" className="size-11 shrink-0 md:hidden" aria-label="More actions">
                            <MoreHorizontal className="size-4" aria-hidden />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        {grid.editable && (
                            <DropdownMenuItem className="min-h-11" disabled={!canClearCell} onSelect={() => setConfirm('cell')}>
                                Clear this mark
                            </DropdownMenuItem>
                        )}
                        {grid.editable && (
                            <DropdownMenuItem
                                className="min-h-11"
                                disabled={readOnly || busy || filled.length === 0}
                                onSelect={() => setConfirm('grid')}
                            >
                                Clear grid
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuItem className="min-h-11" onSelect={exportClass}>
                            Export class
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            {(grid.message || readOnly) && (
                <Alert>
                    <Lock className="size-4" aria-hidden />
                    <AlertTitle>{readOnly ? 'Marks are read only' : 'Note'}</AlertTitle>
                    <AlertDescription>
                        {note?.kind === 'locked'
                            ? `${note.message} Marks you typed are still shown below but were not saved.`
                            : (grid.message ?? 'Entry is closed.')}
                    </AlertDescription>
                </Alert>
            )}
            {note && note.kind !== 'locked' && (
                <Alert variant="destructive" role="alert">
                    <CircleAlert className="size-4" aria-hidden />
                    <AlertTitle>Some marks are not saved</AlertTitle>
                    <AlertDescription>
                        <p>{note.message}</p>
                        {(note.kind === 'offline' || note.kind === 'signin') && (
                            <Button variant="outline" size="sm" className="mt-3 max-md:h-11" onClick={() => dispatch({ type: 'retry' })}>
                                Try again
                            </Button>
                        )}
                    </AlertDescription>
                </Alert>
            )}

            {grid.editable && (
                <div className="flex flex-wrap items-center gap-2 max-md:hidden">
                    <Button variant="outline" className="max-md:h-11" disabled={!canClearCell} onClick={() => setConfirm('cell')}>
                        Clear this mark
                    </Button>
                    <Button
                        variant="outline"
                        className="max-md:h-11"
                        disabled={readOnly || busy || filled.length === 0}
                        onClick={() => setConfirm('grid')}
                    >
                        Clear grid
                    </Button>
                </div>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <div className="min-w-0 max-md:-mx-4 max-md:overflow-x-auto max-md:px-4 max-md:[&_button]:shrink-0 max-md:[&_button]:whitespace-nowrap max-md:[&>div]:flex-nowrap max-md:[&>div>span]:hidden">
                    <GridViewChips view={gv.view} onChange={gv.select} counts={gv.counts} missingLabel="Missing marks" />
                </div>
                <div className="flex items-center gap-2 sm:ml-auto">
                    <GridDensityToggle value={density} onChange={setDensity} />
                    <Button variant="outline" className="max-md:hidden" onClick={exportClass}>
                        <Download className="me-2 size-4" aria-hidden /> Export class
                    </Button>
                </div>
            </div>

            {attention.length > 0 && (
                <ul className="space-y-2" aria-live="polite">
                    {attention.map(([key, cell]) => {
                        const [studentId, componentId] = key.split(':').map(Number);
                        const who = `${names[studentId]}, ${labels[componentId]}`;

                        return (
                            <li key={key} className="rounded-md border p-3 text-sm">
                                {cell.status === 'conflict' && cell.theirs ? (
                                    <>
                                        <p>
                                            <strong>{who}:</strong> {cell.theirs.by ?? 'Someone'} saved {cell.theirs.value ?? 'a cleared mark'}
                                            {cell.theirs.at ? ` at ${formatDateTime(cell.theirs.at)}` : ''}. You typed {cell.draft}.
                                        </p>
                                        <div className="mt-2 flex gap-2">
                                            <Button size="sm" className="max-md:h-11" onClick={() => dispatch({ type: 'keepMine', key })}>
                                                Keep mine
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                className="max-md:h-11"
                                                onClick={() => dispatch({ type: 'takeTheirs', key })}
                                            >
                                                Take theirs
                                            </Button>
                                        </div>
                                    </>
                                ) : (
                                    <p className="text-destructive">
                                        <strong>{who}:</strong> {cell.message}
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            <div
                data-density={density}
                ref={boxRef}
                className={cn('group/grid bg-card relative rounded-xl border max-md:border-0 max-md:bg-transparent', tableBoxClass(fits))}
            >
                <table className="w-full min-w-max border-collapse text-sm max-md:block max-md:min-w-0">
                    <thead className={cn(gridHeaderClass(fits), 'max-md:hidden')}>
                        <tr className="bg-muted/50">
                            <th scope="col" className="bg-muted sticky left-0 z-10 min-w-36 px-3 py-2 text-left font-medium">
                                Student
                            </th>
                            {columns.map((c) => (
                                <th key={c.id} scope="col" className="px-2 py-2 text-center font-medium">
                                    {c.label}
                                    {c.max !== undefined && (
                                        <span className="text-muted-foreground block text-xs font-normal">
                                            0 to {c.max}
                                            {c.weight ? ` · counts ${c.weight}%` : ''}
                                        </span>
                                    )}
                                    {!c.open && <span className="text-muted-foreground block text-xs font-normal">Closed</span>}
                                </th>
                            ))}
                            {grid.parts.map((p) => (
                                <th key={p.key} scope="col" className="text-muted-foreground px-2 py-2 text-center font-medium">
                                    {p.label}
                                </th>
                            ))}
                            <th scope="col" className="px-2 py-2 text-center font-medium">
                                Average
                            </th>
                            <th scope="col" className="px-2 py-2 text-center font-medium">
                                Grade
                            </th>
                        </tr>
                    </thead>
                    <tbody className="max-md:block">
                        {shown.map((s, row) => (
                            <tr
                                key={s.id}
                                id={`pupil-${s.id}`}
                                style={{ '--cols': Math.min(columns.length, 3) } as CSSProperties}
                                className="max-md:bg-card border-t max-md:mb-2 max-md:grid max-md:scroll-mt-36 max-md:grid-cols-[repeat(var(--cols),minmax(0,1fr))] max-md:gap-x-2 max-md:rounded-xl max-md:border max-md:p-3"
                            >
                                <th
                                    scope="row"
                                    className="bg-background sticky left-0 z-10 px-3 py-1 text-left font-normal max-md:static max-md:col-span-full max-md:flex max-md:items-start max-md:gap-2 max-md:bg-transparent max-md:px-0 max-md:pb-2"
                                >
                                    <span className="max-md:min-w-0 max-md:flex-1">
                                        <span className="block max-md:text-sm max-md:font-semibold">{s.name}</span>
                                        <span className="text-muted-foreground text-xs">{s.admission_number}</span>
                                        <span className="max-md:hidden group-data-[density=compact]/grid:md:hidden">
                                            <RowProgress {...completion(state.cells, s.id, columnIds)} />
                                        </span>
                                    </span>
                                    <span className="text-muted-foreground text-right text-xs leading-snug tabular-nums md:hidden">
                                        Average {complete(s.id) ? (results[s.id]?.final ?? '–') : '–'}
                                        <br />
                                        Grade {complete(s.id) ? (results[s.id]?.grade ?? '–') : '–'}
                                    </span>
                                </th>
                                {columns.map((c, col) => {
                                    const key = cellKey(s.id, c.id);
                                    const cell = state.cells[key];
                                    const ind = indicators[cell.status];

                                    return (
                                        <td
                                            key={c.id}
                                            className="px-1 py-1 text-center max-md:flex max-md:flex-col max-md:items-stretch max-md:gap-0.5 max-md:px-0 max-md:py-0 max-md:text-left"
                                        >
                                            <span className="text-muted-foreground text-xs md:hidden">{c.label}</span>
                                            <div className="flex items-center justify-center gap-1">
                                                <Input
                                                    ref={(el) => {
                                                        inputs.current[key] = el;
                                                    }}
                                                    type="text"
                                                    inputMode="numeric"
                                                    autoComplete="off"
                                                    aria-label={`${s.name}, ${c.label}${cell.absent ? ', absent' : ''}`}
                                                    aria-invalid={cell.status === 'error' || cell.status === 'conflict'}
                                                    className="bg-muted/40 hover:border-input focus-visible:bg-background h-11 w-16 border-transparent text-center shadow-none max-md:w-full max-md:min-w-0 max-md:flex-1 group-data-[density=compact]/grid:md:h-8 group-data-[density=compact]/grid:md:w-14"
                                                    value={cell.draft}
                                                    readOnly={readOnly || !c.open}
                                                    placeholder={cell.absent ? 'ABS' : undefined}
                                                    title={cell.absent ? 'Absent' : undefined}
                                                    onFocus={() => setSelected(key)}
                                                    onChange={(e) => dispatch({ type: 'edit', key, draft: e.target.value })}
                                                    onBlur={() => dispatch({ type: 'commit', key })}
                                                    onKeyDown={(e) => move(e, row, col, key)}
                                                />
                                                <span className={`inline-flex w-5 justify-center ${ind?.tone ?? ''}`} title={ind?.label}>
                                                    {ind?.icon}
                                                    <span className="sr-only">{ind?.label}</span>
                                                </span>
                                            </div>
                                        </td>
                                    );
                                })}
                                {grid.parts.map((p) => (
                                    <td key={p.key} className="text-muted-foreground px-2 py-1 text-center tabular-nums max-md:hidden">
                                        {complete(s.id) ? (results[s.id]?.parts?.[p.key] ?? '–') : '–'}
                                    </td>
                                ))}
                                <td className="px-2 py-1 text-center font-medium tabular-nums max-md:hidden">
                                    {complete(s.id) ? (results[s.id]?.final ?? '–') : '–'}
                                </td>
                                <td className="px-2 py-1 text-center font-medium max-md:hidden">
                                    {complete(s.id) ? (results[s.id]?.grade ?? '–') : '–'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={confirm === 'grid' ? 'Clear every mark in this grid?' : `Clear ${selectedName}?`}
                description={
                    confirm === 'grid'
                        ? 'Every mark shown becomes "not entered", not 0. The old values stay in the audit log.'
                        : 'This mark becomes "not entered", not 0. The old value stays in the audit log.'
                }
                confirmLabel={confirm === 'grid' ? 'Clear grid' : 'Clear mark'}
                cancelLabel="Keep marks"
                destructive
                onConfirm={() => clear(confirm === 'grid' ? filled : selected ? [selected] : [])}
            />
            {dialog}
        </div>
    );
}
