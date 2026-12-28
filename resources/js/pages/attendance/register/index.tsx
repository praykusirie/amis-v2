import { StudentHistorySheet } from '@/components/attendance/student-history-sheet';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { TableSkeleton } from '@/components/skeletons';
import { StatCard } from '@/components/stat-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/app-layout';
import { postAttendance } from '@/lib/attendance-api';
import {
    applyServer,
    counts,
    dirtyRows,
    dropEdits,
    type Edits,
    filterRows,
    markAllPresent,
    payload,
    type RegisterFilter,
    STATUS_LABELS,
} from '@/lib/attendance-register';
import { downloadCsv } from '@/lib/csv';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type AttendanceStatus, type RegisterPageProps, type RegisterRow, type TrashEntry } from '@/types/attendance';
import { Head, router } from '@inertiajs/react';
import { CalendarOff, CircleAlert, CircleHelp, Clock, Download, Lock, Search, Trash2, UserCheck, UserX } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Attendance register', href: '/attendance/register' }];

/** A chosen status gets a text label and a tint; the label is the signal, the tint only helps. */
const TINT: Record<AttendanceStatus, string> = {
    present: 'data-[state=on]:bg-success-bg data-[state=on]:text-success',
    absent: 'data-[state=on]:bg-destructive/10 data-[state=on]:text-destructive',
    late: 'data-[state=on]:bg-warning-bg data-[state=on]:text-warning',
    excused: 'data-[state=on]:bg-info-bg data-[state=on]:text-info',
};

export default function RegisterIndex(props: RegisterPageProps) {
    // After a restore the saved rows change on the server, so the page starts again from the new props.
    const [generation, setGeneration] = useState(0);

    return <RegisterPage key={`${props.class_id}-${props.date}-${generation}`} {...props} onRestored={() => setGeneration((g) => g + 1)} />;
}

function RegisterPage({
    today,
    date,
    classes,
    class_id,
    state,
    message,
    term,
    rows: initial,
    can,
    locked,
    trash,
    onRestored,
}: RegisterPageProps & { onRestored: () => void }) {
    const [rows, setRows] = useState<RegisterRow[]>(initial);
    const [edits, setEdits] = useState<Edits>({});
    const [reason, setReason] = useState('');
    const [reasonError, setReasonError] = useState<string>();
    const [saving, setSaving] = useState(false);
    const [loading, setLoading] = useState(false);
    const [problem, setProblem] = useState<{ title: string; text: string } | null>(null);
    const [clearing, setClearing] = useState<{ student?: RegisterRow } | null>(null);
    const [restoring, setRestoring] = useState<TrashEntry | null>(null);
    const [history, setHistory] = useState<{ id: number; name: string } | null>(null);

    const isToday = date === today;
    const editable = (r: RegisterRow) => can.record && (isToday || r.status === null || can.correct);
    const dirty = dirtyRows(rows, edits);
    const needsReason = !isToday && dirty.some((r) => r.version > 0);
    const tally = counts(rows, edits);
    const anyRecorded = rows.some((r) => r.status !== null);
    const [filter, setFilter] = useState<RegisterFilter>('all');
    const [query, setQuery] = useState('');
    const shownRows = filterRows(rows, edits, filter, query);

    function exportDay() {
        downloadCsv(
            `attendance-${date}.csv`,
            ['Admission number', 'Pupil', 'Status', 'Note'],
            rows.map((r) => [
                r.admission_number,
                r.name,
                STATUS_LABELS[(edits[r.student_id]?.status ?? r.status) as AttendanceStatus] ?? 'Not recorded',
                edits[r.student_id]?.note ?? r.note ?? '',
            ]),
        );
    }
    const unsaved = useUnsavedChanges(dirty.length > 0, saving);

    function go(next: { class_id?: string; date?: string }) {
        setLoading(true);
        router.get(
            '/attendance/register',
            { class_id: next.class_id ?? class_id ?? undefined, date: next.date ?? date },
            { preserveScroll: true, onFinish: () => setLoading(false) },
        );
    }

    function setStatus(r: RegisterRow, status: AttendanceStatus | '') {
        // A recorded row cannot be un-chosen here; clearing is its own action.
        if (status === '' && r.status !== null) {
            return;
        }
        setEdits((e) => ({ ...e, [r.student_id]: { status: status === '' ? null : status, note: e[r.student_id]?.note ?? r.note ?? '' } }));
    }

    async function save() {
        setProblem(null);
        setReasonError(undefined);
        if (needsReason && reason.trim().length < 10) {
            setReasonError('Give a reason of at least 10 characters for changing an earlier day.');

            return;
        }
        setSaving(true);
        const out = await postAttendance('register', {
            class_id,
            date,
            rows: payload(rows, edits),
            ...(needsReason ? { reason: reason.trim() } : {}),
        });
        setSaving(false);
        if (out.ok) {
            setRows((rs) => applyServer(rs, out.rows));
            setEdits((e) =>
                dropEdits(
                    e,
                    out.rows.map((r) => r.student_id),
                ),
            );
            setReason('');
            toast.success(
                out.saved === 0 ? 'Nothing had changed.' : `Attendance saved for ${out.saved} ${out.saved === 1 ? 'student' : 'students'}.`,
            );

            return;
        }
        if (out.kind === 'conflict') {
            setRows((rs) => applyServer(rs, out.rows));
            setEdits((e) =>
                dropEdits(
                    e,
                    out.rows.map((r) => r.student_id),
                ),
            );
            setProblem({ title: 'Someone else changed this register', text: `${out.message} Your other choices are still here.` });
        } else if (out.field === 'reason') {
            setReasonError(out.message);
        } else {
            setProblem({ title: 'Not saved', text: out.message });
        }
    }

    async function clear(student?: RegisterRow) {
        const out = await postAttendance('register/clear', { class_id, date, ...(student ? { student_id: student.student_id } : {}) });
        if (out.ok) {
            const gone = student ? [student.student_id] : rows.map((r) => r.student_id);
            setRows((rs) =>
                rs.map((r) =>
                    gone.includes(r.student_id) ? { ...r, status: null, note: null, version: 0, recorded_by: null, updated_at: null } : r,
                ),
            );
            setEdits((e) => dropEdits(e, gone));
            toast.success(student ? 'Moved to Trash for 90 days.' : 'The register was moved to Trash for 90 days.');
            router.reload({ only: ['trash'] });
        } else {
            setProblem({ title: 'Not cleared', text: out.message });
        }
    }

    const classOptions = classes.map((c) => ({ value: String(c.id), label: `${c.name} · ${c.section}` }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Attendance register" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="Attendance register"
                    description={`${term ? `${term.name}. ` : ''}Choose a status for each pupil, then press Save. Rows you leave as not recorded are not saved.`}
                />

                {classes.length > 0 && (
                    <div className="mb-4 grid max-w-2xl gap-3 sm:grid-cols-2">
                        <SelectField
                            id="class_id"
                            label="Class"
                            value={String(class_id ?? '')}
                            placeholder="Choose a class"
                            options={classOptions}
                            onChange={(v) => go({ class_id: v })}
                        />
                        <FormField id="date" label="Date">
                            {(control) => (
                                <div className="flex gap-2">
                                    <Input
                                        {...control}
                                        type="date"
                                        value={date}
                                        max={today}
                                        className="max-md:h-11"
                                        onChange={(e) => e.target.value && go({ date: e.target.value })}
                                    />
                                    {!isToday && (
                                        <Button type="button" variant="outline" className="max-md:h-11" onClick={() => go({ date: today })}>
                                            Today
                                        </Button>
                                    )}
                                </div>
                            )}
                        </FormField>
                    </div>
                )}

                {problem && (
                    <Alert variant="destructive" role="alert" className="mb-4">
                        <CircleAlert className="size-4" aria-hidden />
                        <AlertTitle>{problem.title}</AlertTitle>
                        <AlertDescription>{problem.text}</AlertDescription>
                    </Alert>
                )}

                {loading && <TableSkeleton columns={['Pupil', 'Status', 'Note']} label="Loading the register" />}

                {!loading && state !== 'ready' && (
                    <EmptyState
                        icon={state === 'non_school' ? CalendarOff : undefined}
                        title={
                            {
                                no_class: 'No class to show',
                                no_term: 'No open term for this date',
                                non_school: 'No register this day',
                                future: 'Not yet',
                                no_students: 'No pupils on this list',
                            }[state]
                        }
                        description={message ?? undefined}
                        action={state !== 'no_class' && !isToday ? <Button onClick={() => go({ date: today })}>Go to today</Button> : undefined}
                    />
                )}

                {!loading && state === 'ready' && (
                    <>
                        {locked && (
                            <Alert className="mb-4">
                                <Lock className="size-4" aria-hidden />
                                <AlertTitle>Read only</AlertTitle>
                                <AlertDescription>This term is closed for changes. Ask an administrator to open an edit window.</AlertDescription>
                            </Alert>
                        )}
                        {!can.record && !locked && (
                            <Alert className="mb-4">
                                <Lock className="size-4" aria-hidden />
                                <AlertTitle>View only</AlertTitle>
                                <AlertDescription>The class teachers record this register. You can see it.</AlertDescription>
                            </Alert>
                        )}

                        <div className="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" role="status">
                            <StatCard label="Present" value={tally.present} icon={UserCheck} tone="success" hint={formatDate(date)} />
                            <StatCard label="Absent" value={tally.absent} icon={UserX} tone="brand" hint={`Excused ${tally.excused}`} />
                            <StatCard label="Late" value={tally.late} icon={Clock} tone="warning" hint="Arrived after the bell" />
                            <StatCard
                                label="Not recorded"
                                value={tally.none}
                                icon={CircleHelp}
                                tone="info"
                                hint={tally.none === 0 ? 'Every pupil has a status' : 'Rows left blank are not saved'}
                            />
                        </div>

                        <div className="mb-3 flex flex-wrap items-center gap-2">
                            {can.record && (
                                <span className="flex gap-2 sm:ml-auto">
                                    <Button
                                        variant="outline"
                                        className="max-md:h-11"
                                        disabled={tally.none === 0}
                                        onClick={() => setEdits((e) => markAllPresent(rows, e, editable))}
                                    >
                                        All present
                                    </Button>
                                    {anyRecorded && (
                                        <Button variant="outline" className="max-md:h-11" onClick={() => setClearing({})}>
                                            <Trash2 className="size-4" aria-hidden /> Clear register
                                        </Button>
                                    )}
                                </span>
                            )}
                        </div>

                        <div className="bg-card mb-3 space-y-3 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative min-w-52 flex-1 sm:max-w-sm">
                                    <Search
                                        className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                        aria-hidden
                                    />
                                    <Input
                                        type="search"
                                        aria-label="Search pupils"
                                        placeholder="Search name or admission number"
                                        value={query}
                                        onChange={(e) => setQuery(e.target.value)}
                                        className="pl-9 max-md:h-11"
                                    />
                                </div>
                                <Button variant="outline" className="max-md:h-11 sm:ml-auto" onClick={exportDay}>
                                    <Download className="me-2 size-4" aria-hidden /> Export day
                                </Button>
                            </div>
                            <QuickChips
                                label="Filter the register by status"
                                value={filter}
                                onChange={(k) => setFilter(k as RegisterFilter)}
                                chips={[
                                    { key: 'all', label: 'All', count: rows.length },
                                    { key: 'absent', label: 'Absent', count: tally.absent },
                                    { key: 'late', label: 'Late', count: tally.late },
                                    { key: 'excused', label: 'Excused', count: tally.excused },
                                    { key: 'none', label: 'Not recorded', count: tally.none },
                                ]}
                            />
                        </div>

                        {shownRows.length === 0 && <EmptyState title="No pupils match" description="Change the search or pick another chip." />}

                        <ul className="bg-card divide-y rounded-xl border" aria-label="Pupils">
                            {shownRows.map((r) => {
                                const edit = edits[r.student_id];
                                const status = edit ? edit.status : r.status;
                                const ok = editable(r);

                                return (
                                    <li
                                        key={r.student_id}
                                        className="grid gap-2 p-3 md:grid-cols-[minmax(10rem,1fr)_22rem_minmax(8rem,1fr)] md:items-center"
                                    >
                                        <div>
                                            <p className="font-medium">{r.name}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {r.admission_number}
                                                {r.status === null ? ' · Not recorded' : r.recorded_by ? ` · Saved by ${r.recorded_by}` : ''}
                                            </p>
                                            <Button
                                                variant="link"
                                                className="h-auto p-0 text-xs max-md:h-11"
                                                aria-label={`Attendance history of ${r.name}`}
                                                onClick={() => setHistory({ id: r.student_id, name: r.name })}
                                            >
                                                History
                                            </Button>
                                        </div>
                                        <ToggleGroup
                                            type="single"
                                            variant="outline"
                                            value={status ?? ''}
                                            disabled={!ok}
                                            aria-label={`Attendance for ${r.name}`}
                                            className="grid w-full grid-cols-4"
                                            onValueChange={(v) => setStatus(r, v as AttendanceStatus | '')}
                                        >
                                            {(Object.keys(STATUS_LABELS) as AttendanceStatus[]).map((s) => (
                                                <ToggleGroupItem
                                                    key={s}
                                                    value={s}
                                                    className={cn('h-11 px-1 text-xs sm:text-sm', TINT[s])}
                                                    aria-label={`${STATUS_LABELS[s]}, ${r.name}`}
                                                >
                                                    {STATUS_LABELS[s]}
                                                </ToggleGroupItem>
                                            ))}
                                        </ToggleGroup>
                                        <div className="flex items-center gap-2">
                                            <Input
                                                aria-label={`Note for ${r.name}`}
                                                placeholder="Note (optional)"
                                                maxLength={255}
                                                className="max-md:h-11"
                                                disabled={!ok || status === null}
                                                value={edit ? edit.note : (r.note ?? '')}
                                                onChange={(e) =>
                                                    setEdits((all) => ({ ...all, [r.student_id]: { status: status, note: e.target.value } }))
                                                }
                                            />
                                            {can.record && r.status !== null && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-11 shrink-0"
                                                    aria-label={`Clear ${r.name}`}
                                                    onClick={() => setClearing({ student: r })}
                                                >
                                                    <Trash2 className="size-4" aria-hidden />
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>

                        {can.record && (
                            <div className="bg-background sticky bottom-0 mt-4 flex flex-col gap-3 border-t py-3 sm:flex-row sm:items-end">
                                {needsReason && (
                                    <FormField
                                        id="reason"
                                        label="Reason for changing an earlier day"
                                        required
                                        error={reasonError}
                                        className="sm:max-w-md sm:flex-1"
                                    >
                                        {(control) => (
                                            <Input
                                                {...control}
                                                value={reason}
                                                maxLength={255}
                                                className="max-md:h-11"
                                                onChange={(e) => setReason(e.target.value)}
                                            />
                                        )}
                                    </FormField>
                                )}
                                <Button className="max-md:h-11 sm:ml-auto" disabled={dirty.length === 0 || saving} onClick={() => void save()}>
                                    {saving ? (
                                        <InlineSpinner label="Saving…" />
                                    ) : dirty.length === 0 ? (
                                        'Save attendance'
                                    ) : (
                                        `Save attendance (${dirty.length})`
                                    )}
                                </Button>
                            </div>
                        )}
                    </>
                )}

                {trash.length > 0 && (
                    <section className="mt-8" aria-labelledby="trash-heading">
                        <h2 id="trash-heading" className="text-lg font-semibold">
                            Trash
                        </h2>
                        <p className="text-muted-foreground mb-3 text-sm">Cleared registers of this class are kept for 90 days.</p>
                        <ul className="bg-card divide-y rounded-xl border" aria-label="Cleared registers">
                            {trash.map((t) => (
                                <li key={t.id} className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <p className="font-medium">{formatDate(t.date)}</p>
                                        <p className="text-muted-foreground text-xs">
                                            Cleared by {t.cleared_by ?? 'a former user'} on {formatDate(t.cleared_at)} · {t.days_left}{' '}
                                            {t.days_left === 1 ? 'day' : 'days'} left ·{' '}
                                            {(Object.keys(STATUS_LABELS) as AttendanceStatus[])
                                                .filter((s) => t.counts[s])
                                                .map((s) => `${STATUS_LABELS[s]} ${t.counts[s]}`)
                                                .join(', ')}
                                        </p>
                                    </div>
                                    {can.restore ? (
                                        <Button variant="outline" className="max-md:h-11" onClick={() => setRestoring(t)}>
                                            Restore
                                        </Button>
                                    ) : (
                                        <span className="text-muted-foreground text-xs">Ask a head or administrator to restore</span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            {unsaved.dialog}
            <StudentHistorySheet student={history} onClose={() => setHistory(null)} />
            <ConfirmDialog
                open={restoring !== null}
                onOpenChange={(o) => !o && setRestoring(null)}
                title={`Restore the register for ${restoring ? formatDate(restoring.date) : ''}?`}
                description="The cleared attendance comes back exactly as it was. If attendance was recorded again for that day, the restore is refused."
                confirmLabel="Restore"
                cancelLabel="Keep in Trash"
                onConfirm={() =>
                    new Promise<void>((done) =>
                        router.post(
                            `/attendance/trash/${restoring?.id}/restore`,
                            {},
                            {
                                preserveScroll: true,
                                onSuccess: () => onRestored(),
                                onError: (errors) =>
                                    setProblem({ title: 'Not restored', text: Object.values(errors)[0] ?? 'The register could not be restored.' }),
                                onFinish: () => done(),
                            },
                        ),
                    )
                }
            />
            <ConfirmDialog
                open={clearing !== null}
                onOpenChange={(o) => !o && setClearing(null)}
                title={clearing?.student ? `Clear ${clearing.student.name}?` : 'Clear this register?'}
                description="The saved attendance goes to Trash for 90 days and these pupils show as not recorded. Someone allowed to restore can bring it back from the Trash on this page."
                confirmLabel="Move to Trash"
                cancelLabel="Keep"
                destructive
                onConfirm={() => clear(clearing?.student)}
            />
        </AppLayout>
    );
}
