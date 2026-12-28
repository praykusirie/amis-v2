import { TermTotalsDialog } from '@/components/attendance/term-totals-dialog';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { SelectField } from '@/components/form/select-field';
import { PageHeader } from '@/components/page-header';
import { TableSkeleton } from '@/components/skeletons';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/dates';
import { formatDays, SOURCE_LABELS } from '@/lib/term-totals';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type TermTotalsPageProps, type TotalsRow, type TotalsSource } from '@/types/attendance';
import { Head, router } from '@inertiajs/react';
import { Archive, CircleAlert, Lock, Pencil, RefreshCw, Users } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Term totals', href: '/attendance/term-totals' }];

const SOURCE_ICON = { auto: RefreshCw, manual: Pencil, legacy: Archive } as const;

/** Value plus how it got there. A blank number says "not set" to a screen reader; the badge is text and an icon, never colour alone. */
function Figure({ value, source }: { value: number | null; source: TotalsSource | null }) {
    const Icon = source ? SOURCE_ICON[source] : null;

    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="min-w-8 text-right font-medium tabular-nums">
                {formatDays(value)}
                {value === null && <span className="sr-only">Not set</span>}
            </span>
            {Icon && source && value !== null && (
                <span
                    className={cn(
                        'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs',
                        source === 'auto' ? 'text-muted-foreground' : 'bg-info-bg text-info border-info/30',
                    )}
                >
                    <Icon className="size-3" aria-hidden />
                    {SOURCE_LABELS[source]}
                </span>
            )}
        </div>
    );
}

export default function TermTotalsIndex({ classes, terms, class_id, term_id, state, message, rows, locked, can, section }: TermTotalsPageProps) {
    const [loading, setLoading] = useState(false);
    const [editing, setEditing] = useState<TotalsRow | null>(null);
    const [confirm, setConfirm] = useState<'class' | 'section' | null>(null);
    const [problem, setProblem] = useState<string | null>(null);

    const className = classes.find((c) => c.id === class_id)?.name ?? 'this class';
    const termName = terms.find((t) => t.id === term_id)?.name ?? '';

    function go(next: { class_id?: string; term_id?: string }) {
        setLoading(true);
        router.get(
            '/attendance/term-totals',
            { class_id: next.class_id ?? class_id ?? undefined, term_id: next.term_id ?? term_id ?? undefined },
            { preserveScroll: true, onFinish: () => setLoading(false) },
        );
    }

    function post(url: string, body: Record<string, number | null | undefined>) {
        setProblem(null);

        return new Promise<void>((done) =>
            router.post(url, body, {
                preserveScroll: true,
                onError: (errors) => setProblem(Object.values(errors)[0] ?? 'This could not be done.'),
                onFinish: () => done(),
            }),
        );
    }

    const edit = (r: TotalsRow) =>
        can.edit ? (
            <Button variant="outline" className="max-md:h-11" onClick={() => setEditing(r)} aria-label={`Edit totals for ${r.name}`}>
                <Pencil className="size-4" aria-hidden /> Edit
            </Button>
        ) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Term totals" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="Term totals"
                    description="Days of school and days absent for each pupil. Report cards print these numbers, and only these. They change when someone presses Sync or types a number, never by opening this page."
                    action={
                        <div className="flex flex-wrap gap-2">
                            {can.section && (
                                <Button variant="outline" className="max-md:h-11" onClick={() => setConfirm('section')}>
                                    <Users className="size-4" aria-hidden /> Sync whole section
                                </Button>
                            )}
                            {can.sync && state !== 'no_class' && (
                                <Button className="max-md:h-11" onClick={() => setConfirm('class')}>
                                    <RefreshCw className="size-4" aria-hidden /> Sync term totals
                                </Button>
                            )}
                        </div>
                    }
                />

                {classes.length > 0 && (
                    <div className="mb-4 grid max-w-2xl gap-3 sm:grid-cols-2">
                        <SelectField
                            id="class_id"
                            label="Class"
                            value={String(class_id ?? '')}
                            placeholder="Choose a class"
                            options={classes.map((c) => ({ value: String(c.id), label: `${c.name} · ${c.section}` }))}
                            onChange={(v) => go({ class_id: v })}
                        />
                        <SelectField
                            id="term_id"
                            label="Term"
                            value={String(term_id ?? '')}
                            placeholder="Choose a term"
                            options={terms.map((t) => ({ value: String(t.id), label: t.name }))}
                            onChange={(v) => go({ term_id: v })}
                        />
                    </div>
                )}

                {problem && (
                    <Alert variant="destructive" role="alert" className="mb-4">
                        <CircleAlert className="size-4" aria-hidden />
                        <AlertTitle>Not done</AlertTitle>
                        <AlertDescription>{problem}</AlertDescription>
                    </Alert>
                )}
                {locked && (
                    <Alert className="mb-4">
                        <Lock className="size-4" aria-hidden />
                        <AlertTitle>Read only</AlertTitle>
                        <AlertDescription>This term is closed for changes. Ask an administrator to open an edit window.</AlertDescription>
                    </Alert>
                )}
                {!can.sync && !locked && state === 'ready' && (
                    <Alert className="mb-4">
                        <Lock className="size-4" aria-hidden />
                        <AlertTitle>View only</AlertTitle>
                        <AlertDescription>The class teachers, heads and deputies sync and correct these numbers. You can see them.</AlertDescription>
                    </Alert>
                )}

                {loading && <TableSkeleton columns={['Pupil', 'Days of school', 'Days absent', 'Last change']} label="Loading term totals" />}

                {!loading && state !== 'ready' && (
                    <EmptyState
                        title={{ no_class: 'No class to show', no_term: 'No term yet', no_students: 'No pupils on this list' }[state]}
                        description={message ?? undefined}
                    />
                )}

                {!loading && state === 'ready' && (
                    <>
                        <div className="hidden md:block">
                            <div className="bg-card rounded-xl border">
                                <Table>
                                    <caption className="sr-only">
                                        Term totals for {className}, {termName}
                                    </caption>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Pupil</TableHead>
                                            <TableHead>Days of school</TableHead>
                                            <TableHead>Days absent</TableHead>
                                            <TableHead>Last change</TableHead>
                                            {can.edit && <TableHead className="w-28" />}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((r) => (
                                            <TableRow key={r.student_id}>
                                                <TableCell>
                                                    <p className="font-medium">{r.name}</p>
                                                    <p className="text-muted-foreground text-xs">{r.admission_number}</p>
                                                </TableCell>
                                                <TableCell>
                                                    <Figure value={r.days_of_school} source={r.days_of_school_source} />
                                                </TableCell>
                                                <TableCell>
                                                    <Figure value={r.days_absent} source={r.days_absent_source} />
                                                </TableCell>
                                                <TableCell className="text-muted-foreground text-xs">
                                                    {r.updated_at
                                                        ? `${formatDateTime(r.updated_at)}${r.updated_by ? ` · ${r.updated_by}` : ''}`
                                                        : 'Not synced yet'}
                                                </TableCell>
                                                {can.edit && <TableCell>{edit(r)}</TableCell>}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>

                        <ul className="bg-card divide-y rounded-xl border md:hidden" aria-label={`Term totals for ${className}, ${termName}`}>
                            {rows.map((r) => (
                                <li key={r.student_id} className="flex flex-col gap-3 p-3">
                                    <div>
                                        <p className="font-medium">{r.name}</p>
                                        <p className="text-muted-foreground text-xs">{r.admission_number}</p>
                                    </div>
                                    <dl className="grid grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <dt className="text-muted-foreground text-xs">Days of school</dt>
                                            <dd>
                                                <Figure value={r.days_of_school} source={r.days_of_school_source} />
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground text-xs">Days absent</dt>
                                            <dd>
                                                <Figure value={r.days_absent} source={r.days_absent_source} />
                                            </dd>
                                        </div>
                                    </dl>
                                    {!r.updated_at && <p className="text-muted-foreground text-xs">Not synced yet</p>}
                                    {edit(r)}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>

            {class_id !== null && term_id !== null && (
                <TermTotalsDialog row={editing} classId={class_id} termId={term_id} onClose={() => setEditing(null)} />
            )}
            <ConfirmDialog
                open={confirm === 'class'}
                onOpenChange={(o) => !o && setConfirm(null)}
                title={`Sync term totals for ${className}?`}
                description="This fills days of school and days absent from the saved registers. Late counts as present, and excused is not absent. Numbers someone typed in, or imported from the old system, are kept as they are and a sync never changes them. Blank boxes are filled. A pupil with no saved register day stays blank."
                confirmLabel="Sync term totals"
                cancelLabel="Do not sync"
                onConfirm={() => post('/attendance/term-totals/sync', { class_id, term_id })}
            />
            <ConfirmDialog
                open={confirm === 'section'}
                onOpenChange={(o) => !o && setConfirm(null)}
                title={`Sync every class in ${section?.name ?? 'this section'}?`}
                description="This runs in the background for each class of the section and may take a minute. Typed or imported numbers are kept, and a class whose term is closed is skipped."
                confirmLabel="Sync the section"
                cancelLabel="Do not sync"
                onConfirm={() => post('/attendance/term-totals/sync-section', { section_id: section?.id, term_id })}
            />
        </AppLayout>
    );
}
