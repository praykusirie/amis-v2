import { indicators } from '@/components/assessment/cell-indicators';
import { GridSummaryBar } from '@/components/assessment/grid-summary-bar';
import { GridViewChips } from '@/components/assessment/grid-view-chips';
import { JumpToPupil } from '@/components/assessment/jump-to-pupil';
import { LockedChip } from '@/components/assessment/locked-chip';
import { RatingPills } from '@/components/assessment/rating-pills';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { SelectField } from '@/components/form/select-field';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useGridView } from '@/hooks/use-grid-view';
import { useOwnVisit } from '@/hooks/use-own-visit';
import AppLayout from '@/layouts/app-layout';
import { downloadCsv } from '@/lib/csv';
import { formatDateTime } from '@/lib/dates';
import { postRatings } from '@/lib/marks-api';
import { pillsFor } from '@/lib/rating-pills';
import { cellKey, cellsToSend, hasUnsaved, initRatings, pendingKeys, ratingsReducer, type RatingsState, type ServerRating } from '@/lib/ratings-grid';
import { type BreadcrumbItem } from '@/types';
import { type SkillPageProps } from '@/types/assessment';
import { Head } from '@inertiajs/react';
import { CircleAlert, Download, Lock, MoreHorizontal } from 'lucide-react';
import { useEffect, useReducer, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Skill ratings', href: '/assessment/skills' }];

/** The most cells one request carries; the server refuses more. */
const CHUNK = 500;

const emptyTitle: Record<string, string> = {
    no_selection: 'Choose a class',
    no_students: 'No students to rate',
    no_scheme: 'No scheme for this class yet',
    no_term: 'No term yet',
};

export default function SkillsIndex(props: SkillPageProps) {
    const { term, classes, classes_note, grid, selection } = props;
    const { loading, get } = useOwnVisit();
    // Phones: once a grid is showing, the class folds into one line with a Change button.
    const [changing, setChanging] = useState(false);
    const go = (classId: string) => {
        setChanging(false);

        return get('/assessment/skills', classId ? { class_id: classId } : {}, { preserveScroll: true });
    };
    const folded = grid.state === 'ready' && term !== null && !changing && !classes_note;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Skill ratings" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="Skill ratings"
                    description="Nursery, Junior and Senior for the current term. Choose a level for each competency. It saves by itself."
                />

                {classes_note && <EmptyState title="No classes to choose from" description={classes_note} />}

                {folded && (
                    <div className="bg-card mb-3 flex items-center gap-2 rounded-xl border py-2 pr-2 pl-3 md:hidden">
                        <p className="min-w-0 flex-1 truncate text-sm font-semibold">{classes.find((c) => c.id === selection.class_id)?.name}</p>
                        <Button variant="outline" className="h-11 shrink-0" onClick={() => setChanging(true)}>
                            Change
                        </Button>
                    </div>
                )}

                <div className={`mb-4 grid gap-3 sm:grid-cols-2 ${classes_note ? 'hidden' : ''} ${folded ? 'max-md:hidden' : ''}`}>
                    <SelectField
                        id="class_id"
                        label="Class"
                        value={String(selection.class_id ?? '')}
                        placeholder="Choose a class"
                        options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                        onChange={go}
                    />
                </div>

                {classes_note ? null : loading ? (
                    <TableSkeleton columns={['Student', 'Competency']} label="Loading ratings" />
                ) : grid.state === 'ready' && term ? (
                    <Sheet key={`${term.id}-${selection.class_id}`} props={props} />
                ) : (
                    <EmptyState title={emptyTitle[grid.state] ?? 'Nothing to show'} description={grid.message ?? undefined} />
                )}
            </div>
        </AppLayout>
    );
}

function Sheet({ props }: { props: SkillPageProps }) {
    const { grid, term, selection } = props;
    const competencies = grid.categories.flatMap((c) => c.competencies);
    const [state, dispatch] = useReducer(ratingsReducer, undefined, (): RatingsState =>
        initRatings(
            grid.students.flatMap((s) =>
                competencies.map((c) => ({
                    studentId: s.id,
                    criterionId: c.id,
                    option: s.cells[c.id]?.option_id ?? null,
                    version: s.cells[c.id]?.version ?? 0,
                })),
            ),
            grid.editable,
        ),
    );
    const [note, setNote] = useState<{ kind: string; message: string } | null>(null);
    const [selected, setSelected] = useState<string | null>(null);
    const [confirm, setConfirm] = useState<'cell' | 'grid' | null>(null);
    const { dialog } = useUnsavedChanges(hasUnsaved(state));
    const gv = useGridView(
        state.cells,
        grid.students.map((s) => s.id),
        competencies.map((c) => c.id),
    );

    const target = { level_term_id: term?.id, class_id: selection.class_id };

    // One request at a time: choices made while it is on its way go out in the next one.
    useEffect(() => {
        const keys = pendingKeys(state).slice(0, CHUNK);
        if (keys.length === 0) {
            return;
        }
        dispatch({ type: 'sendStart', keys });
        void postRatings('skills', { ...target, cells: cellsToSend(state, keys, 'competency_id') }).then((out) => {
            if (out.ok) {
                setNote(null);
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
            competency_id: Number(k.split(':')[1]),
            version: state.cells[k].version,
        }));
        dispatch({ type: 'sendStart', keys });
        const out = await postRatings('skills/clear', { ...target, cells });
        if (out.ok) {
            setNote(null);
            dispatch({ type: 'cleared', results: out.data.cells });
        } else if (out.kind === 'conflict') {
            setNote({ kind: 'conflict', message: out.message });
            // All or nothing: the cells that did not conflict were not cleared, so they stop saving.
            dispatch({ type: 'clearFailed' });
            dispatch({ type: 'sendResult', results: out.cells.map((c: ServerRating) => ({ ...c, status: 'conflict' as const })) });
        } else if (out.kind === 'locked') {
            setNote({ kind: 'locked', message: out.message });
            dispatch({ type: 'sendFailed', kind: 'locked', message: out.message });
        } else {
            setNote({ kind: 'refused', message: out.message });
            dispatch({ type: 'clearFailed' });
        }
    }

    const readOnly = state.locked;
    const names = Object.fromEntries(grid.students.map((s) => [s.id, s.name]));
    const labels = Object.fromEntries(competencies.map((c) => [c.id, c.label]));
    const levels = Object.fromEntries(grid.options.map((o) => [o.id, o.label]));
    const attention = Object.entries(state.cells).filter(([, c]) => c.status === 'error' || c.status === 'conflict');
    const unsaved = hasUnsaved(state);
    const busy = state.inFlight !== null || unsaved;
    const canClearCell = selected !== null && state.cells[selected]?.stored !== null && !readOnly && !busy;
    const filled = Object.entries(state.cells)
        .filter(([, c]) => c.stored !== null)
        .map(([k]) => k);
    const selectedName = selected ? `${names[Number(selected.split(':')[0])]}, ${labels[Number(selected.split(':')[1])]}` : '';

    const totalCells = grid.students.length * competencies.length;
    const shown = grid.students.filter((s) => gv.shows(s.id));

    function jumpTo(studentId: number) {
        const card = document.getElementById(`pupil-${studentId}`);
        if (card instanceof HTMLDetailsElement) {
            card.open = true;
        }
        card?.scrollIntoView({ block: 'start' });
        card?.querySelector<HTMLButtonElement>('button[role="radio"][tabindex="0"]:not([disabled])')?.focus({ preventScroll: true });
    }

    function exportClass() {
        downloadCsv(
            'skill-ratings.csv',
            ['Admission number', 'Student', ...competencies.map((c) => c.label)],
            grid.students.map((s) => [
                s.admission_number,
                s.name,
                ...competencies.map((c) => {
                    const stored = state.cells[cellKey(s.id, c.id)]?.stored;

                    return stored == null ? '' : (levels[stored] ?? '');
                }),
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
                        noun="ratings"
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
                                Clear this rating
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
                    <AlertTitle>{readOnly ? 'Ratings are read only' : 'Note'}</AlertTitle>
                    <AlertDescription>
                        {note?.kind === 'locked'
                            ? `${note.message} Levels you chose are still shown below but were not saved.`
                            : (grid.message ?? 'Entry is closed.')}
                    </AlertDescription>
                </Alert>
            )}
            {note && note.kind !== 'locked' && (
                <Alert variant="destructive" role="alert">
                    <CircleAlert className="size-4" aria-hidden />
                    <AlertTitle>Some ratings are not saved</AlertTitle>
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

            <details className="bg-card rounded-xl border md:hidden">
                <summary className="flex min-h-11 cursor-pointer flex-wrap items-center gap-x-2 gap-y-1 px-3 py-2 text-sm">
                    <span className="text-muted-foreground">Levels</span>
                    {pillsFor(grid.options).map(({ option: o, short }) => (
                        <span key={o.id} className="bg-muted inline-flex rounded-full border px-2 text-xs font-semibold">
                            {short}
                        </span>
                    ))}
                    <span className="text-muted-foreground ml-auto text-xs">What they mean</span>
                </summary>
                <dl className="grid gap-2 border-t p-2 text-sm" aria-label="Level descriptions">
                    {pillsFor(grid.options).map(({ option: o, short }) => (
                        <div key={o.id} className="rounded-md border p-2">
                            <dt className="font-medium">
                                <span className="bg-muted me-1.5 inline-flex rounded-full border px-2 text-xs font-semibold">{short}</span>
                                {o.label}
                                {o.legend && <span className="text-muted-foreground font-normal"> ({o.legend})</span>}
                            </dt>
                            {o.description && <dd className="text-muted-foreground text-xs">{o.description}</dd>}
                        </div>
                    ))}
                </dl>
            </details>
            <dl className="grid gap-2 text-sm max-md:hidden sm:grid-cols-2 lg:grid-cols-4" aria-label="Levels">
                {pillsFor(grid.options).map(({ option: o, short }) => (
                    <div key={o.id} className="rounded-md border p-2">
                        <dt className="font-medium">
                            <span className="bg-muted me-1.5 inline-flex rounded-full border px-2 text-xs font-semibold">{short}</span>
                            {o.label}
                            {o.legend && <span className="text-muted-foreground font-normal"> ({o.legend})</span>}
                        </dt>
                        {o.description && <dd className="text-muted-foreground text-xs">{o.description}</dd>}
                    </div>
                ))}
            </dl>

            {grid.editable && (
                <div className="flex flex-wrap items-center gap-2 max-md:hidden">
                    <Button variant="outline" className="max-md:h-11" disabled={!canClearCell} onClick={() => setConfirm('cell')}>
                        Clear this rating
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
                    <GridViewChips view={gv.view} onChange={gv.select} counts={gv.counts} missingLabel="Missing ratings" />
                </div>
                <Button variant="outline" className="max-md:hidden sm:ml-auto" onClick={exportClass}>
                    <Download className="me-2 size-4" aria-hidden /> Export class
                </Button>
            </div>

            <div className="space-y-3">
                {shown.map((s, i) => {
                    const rated = competencies.filter((c) => state.cells[cellKey(s.id, c.id)]?.stored !== null).length;

                    return (
                        <details key={s.id} id={`pupil-${s.id}`} open={i === 0} className="bg-card scroll-mt-36 rounded-xl border">
                            <summary className="flex min-h-11 cursor-pointer flex-wrap items-center gap-x-3 px-3 py-2">
                                <span className="font-medium">{s.name}</span>
                                <span className="text-muted-foreground text-xs">{s.admission_number}</span>
                                {s.locked && <LockedChip />}
                                <span className="text-muted-foreground ml-auto text-xs">
                                    {rated} of {competencies.length} rated
                                </span>
                            </summary>
                            {s.hidden_count > 0 && (
                                <p className="text-muted-foreground border-t px-3 py-2 text-xs">
                                    {s.hidden_count} {s.hidden_count === 1 ? 'rating' : 'ratings'} from another scheme this term are kept, not shown.
                                </p>
                            )}
                            {grid.categories.map((cat) => (
                                <section key={cat.id} className="border-t" aria-label={cat.name}>
                                    <h3 className="bg-muted/50 px-3 py-1.5 text-xs font-semibold tracking-wide uppercase">{cat.name}</h3>
                                    <ul>
                                        {cat.competencies.map((c) => {
                                            const key = cellKey(s.id, c.id);
                                            const cell = state.cells[key];
                                            const ind = indicators[cell.status];

                                            return (
                                                <li
                                                    key={c.id}
                                                    className="flex flex-col gap-1 border-t px-3 py-1.5 sm:flex-row sm:items-center sm:gap-3"
                                                >
                                                    <span className="flex-1 text-sm" title={c.name}>
                                                        {c.label}
                                                    </span>
                                                    <div className="flex items-center gap-1">
                                                        <RatingPills
                                                            options={grid.options}
                                                            value={cell.option}
                                                            disabled={readOnly || s.locked === true}
                                                            invalid={cell.status === 'error' || cell.status === 'conflict'}
                                                            label={`${s.name}, ${c.label}`}
                                                            onChoose={(option) => dispatch({ type: 'choose', key, option })}
                                                            onFocus={() => setSelected(key)}
                                                        />
                                                        <span className={`inline-flex w-5 justify-center ${ind?.tone ?? ''}`} title={ind?.label}>
                                                            {ind?.icon}
                                                            <span className="sr-only">{ind?.label}</span>
                                                        </span>
                                                    </div>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </section>
                            ))}
                        </details>
                    );
                })}
            </div>

            {attention.length > 0 && (
                <ul className="space-y-2" aria-live="polite">
                    {attention.map(([key, cell]) => {
                        const [studentId, competencyId] = key.split(':').map(Number);
                        const who = `${names[studentId]}, ${labels[competencyId]}`;

                        return (
                            <li key={key} className="rounded-md border p-3 text-sm">
                                {cell.status === 'conflict' && cell.theirs ? (
                                    <>
                                        <p>
                                            <strong>{who}:</strong> {cell.theirs.by ?? 'Someone'} saved{' '}
                                            {cell.theirs.option === null ? 'a cleared rating' : levels[cell.theirs.option]}
                                            {cell.theirs.at ? ` at ${formatDateTime(cell.theirs.at)}` : ''}. You chose{' '}
                                            {cell.option === null ? 'nothing' : levels[cell.option]}.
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

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={confirm === 'grid' ? 'Clear every rating in this class?' : `Clear ${selectedName}?`}
                description={
                    confirm === 'grid'
                        ? 'Every rating shown becomes "not rated", not a level. The old levels stay in the audit log.'
                        : 'This rating becomes "not rated", not a level. The old level stays in the audit log.'
                }
                confirmLabel={confirm === 'grid' ? 'Clear grid' : 'Clear rating'}
                cancelLabel="Keep ratings"
                destructive
                onConfirm={() => clear(confirm === 'grid' ? filled : selected ? [selected] : [])}
            />
            {dialog}
        </div>
    );
}
