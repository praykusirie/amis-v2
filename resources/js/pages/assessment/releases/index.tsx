import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Progress } from '@/components/ui/progress';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/dates';
import { type BreadcrumbItem } from '@/types';
import { type ReleaseSectionRow, type ReleaseTermOption } from '@/types/assessment';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CircleAlert, ClipboardList, Info } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    terms: ReleaseTermOption[];
    selected: ReleaseTermOption | null;
    sections: ReleaseSectionRow[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Release results', href: '/assessment/releases' }];

const STATES: Record<ReleaseSectionRow['state'], { variant: StatusVariant; label: string }> = {
    not_released: { variant: 'inactive', label: 'Not released' },
    freezing: { variant: 'pending', label: 'Freezing results' },
    released: { variant: 'success', label: 'Released to parents' },
    withdrawn: { variant: 'warning', label: 'Withdrawn: hidden from parents' },
    failed: { variant: 'error', label: 'Freeze failed' },
};

function WithdrawDialog({ section, onClose }: { section: ReleaseSectionRow; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <Dialog open onOpenChange={(open) => !open && !form.processing && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Withdraw the release for {section.name}?</DialogTitle>
                    <DialogDescription>
                        Parents will stop seeing these results at once. Nothing is deleted, and you can release again later.
                    </DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/assessment/releases/${section.release_id}/withdraw`, { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <FormField
                        id="reason"
                        label="Reason"
                        required
                        helper="At least 10 characters. It is kept in the audit log."
                        error={form.errors.reason}
                    >
                        {(control) => (
                            <Textarea {...control} rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                        )}
                    </FormField>
                    <DialogFooter className="gap-2 max-md:flex-col-reverse">
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing} className="max-md:h-11">
                            Keep released
                        </Button>
                        <Button type="submit" variant="destructive" disabled={form.processing} className="max-md:h-11">
                            {form.processing ? <InlineSpinner label="Withdrawing…" /> : 'Withdraw release'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function FreezePanel({ progress, stale }: { progress: NonNullable<ReleaseSectionRow['progress']>; stale: boolean }) {
    const percent = progress.total === 0 ? 0 : Math.round((progress.done / progress.total) * 100);

    return (
        <div role="status" className="bg-card space-y-2 rounded-xl border p-3 text-sm">
            <p className="font-medium">
                Freezing results: {progress.done} of {progress.total} pupils
            </p>
            <Progress value={percent} aria-label="Freezing progress" />
            <p className="text-muted-foreground">
                {stale
                    ? 'This has not moved for a while. Try again to restart it.'
                    : 'Parents see nothing until every result is frozen. You may leave this page; it keeps going and updates here.'}
            </p>
        </div>
    );
}

function SectionCard({
    section,
    termLabel,
    onRelease,
    onWithdraw,
    onRetry,
}: {
    section: ReleaseSectionRow;
    termLabel: string;
    onRelease: () => void;
    onWithdraw: () => void;
    onRetry: () => void;
}) {
    const state = STATES[section.state];
    const t = section.totals;

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-wrap items-center gap-2">
                    <CardTitle className="text-lg">{section.name}</CardTitle>
                    <StatusPill variant={state.variant}>{state.label}</StatusPill>
                </div>
                <CardDescription>
                    {termLabel}. {section.state === 'released' && section.released_at ? `Released ${formatDateTime(section.released_at)}.` : null}
                    {section.state === 'withdrawn' && section.withdrawn_at
                        ? `Withdrawn ${formatDateTime(section.withdrawn_at)}: ${section.withdraw_reason ?? ''}`
                        : null}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                    <div>
                        <dt className="text-muted-foreground">Classes with marks</dt>
                        <dd className="text-lg font-semibold tabular-nums">{t.classes_with_marks}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Pupils</dt>
                        <dd className="text-lg font-semibold tabular-nums">{t.pupils}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Results to freeze</dt>
                        <dd className="text-lg font-semibold tabular-nums">{t.results - t.frozen}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Pupils with no marks</dt>
                        <dd className="text-lg font-semibold tabular-nums">{t.pupils_without_marks}</dd>
                    </div>
                </dl>
                {section.state === 'freezing' && section.progress && <FreezePanel progress={section.progress} stale={section.can_retry} />}
                {section.state === 'failed' && (
                    <Alert variant="destructive">
                        <CircleAlert aria-hidden />
                        <AlertTitle>Freezing stopped</AlertTitle>
                        <AlertDescription>
                            Parents cannot see these results yet.{' '}
                            {section.can_retry ? 'Try again; what is already frozen is kept.' : 'Ask an administrator to try again.'}
                        </AlertDescription>
                    </Alert>
                )}
                {section.state === 'released' && section.not_frozen ? (
                    <Alert>
                        <Info aria-hidden />
                        <AlertTitle>{section.not_frozen} results could not be frozen</AlertTitle>
                        <AlertDescription>Parents do not see them. They are usually results marked under two scheme versions.</AlertDescription>
                    </Alert>
                ) : null}
                <p className="text-muted-foreground flex items-start gap-2 text-sm">
                    <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                    Missing marks do not stop a release. They are shown so you know what parents will not see.
                </p>
                {section.classes.length === 0 ? (
                    <EmptyState title="No classes" description="This section has no active classes with pupils for this term." icon={ClipboardList} />
                ) : (
                    <div className="bg-card rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Class</TableHead>
                                    <TableHead className="text-right">Pupils</TableHead>
                                    <TableHead className="text-right">With marks</TableHead>
                                    <TableHead className="text-right">No marks</TableHead>
                                    <TableHead className="text-right">Results</TableHead>
                                    <TableHead className="text-right">Frozen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {section.classes.map((c) => (
                                    <TableRow key={c.class_id}>
                                        <TableCell className="font-medium">{c.name}</TableCell>
                                        <TableCell className="text-right tabular-nums">{c.pupils}</TableCell>
                                        <TableCell className="text-right tabular-nums">{c.pupils_with_marks}</TableCell>
                                        <TableCell className="text-right tabular-nums">{c.pupils_without_marks}</TableCell>
                                        <TableCell className="text-right tabular-nums">{c.results}</TableCell>
                                        <TableCell className="text-right tabular-nums">{c.frozen}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContent>
            {(section.state === 'not_released' || section.state === 'withdrawn' || section.can_withdraw || section.can_retry) && (
                <CardFooter className="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center sm:justify-end">
                    {section.blocked && (section.state === 'not_released' || section.state === 'withdrawn') && (
                        <p id={`blocked-${section.id}`} className="text-muted-foreground flex items-center gap-2 text-sm sm:mr-auto">
                            <CircleAlert className="size-4 shrink-0" aria-hidden /> {section.blocked}
                        </p>
                    )}
                    {section.can_retry && (
                        <Button onClick={onRetry} className="max-md:h-11">
                            Try again
                        </Button>
                    )}
                    {section.can_withdraw && (
                        <Button variant="outline" onClick={onWithdraw} className="max-md:h-11">
                            Withdraw release
                        </Button>
                    )}
                    {(section.state === 'not_released' || section.state === 'withdrawn') && (
                        <Button
                            onClick={onRelease}
                            disabled={!section.can_release}
                            aria-describedby={section.blocked ? `blocked-${section.id}` : undefined}
                            className="max-md:h-11"
                        >
                            {section.state === 'withdrawn' ? 'Release again' : 'Release results'}
                        </Button>
                    )}
                </CardFooter>
            )}
        </Card>
    );
}

export default function ReleasesIndex({ terms, selected, sections }: Props) {
    const [loading, setLoading] = useState(false);
    const [releasing, setReleasing] = useState<ReleaseSectionRow | null>(null);
    const [withdrawing, setWithdrawing] = useState<ReleaseSectionRow | null>(null);
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    useEffect(() => {
        const stop = router.on('finish', () => setLoading(false));
        return stop;
    }, []);

    const freezing = sections.some((s) => s.state === 'freezing');
    useEffect(() => {
        if (!freezing) {
            return;
        }
        const timer = setInterval(() => router.reload({ only: ['sections'] }), 3000);
        return () => clearInterval(timer);
    }, [freezing]);

    function chooseTerm(id: string) {
        router.get('/assessment/releases', { level_term: id }, { preserveState: true, onStart: () => setLoading(true) });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Release results" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="Release results"
                    description="Release a section's results of a closed term to its parents. Results are frozen first, so a later change to a mark never alters what parents saw."
                />

                {terms.length === 0 || selected === null ? (
                    <EmptyState title="Nothing to release" description="There is no term for your sections yet." icon={ClipboardList} />
                ) : (
                    <div className="space-y-6">
                        <div className="max-w-md">
                            <SelectField
                                id="level_term"
                                label="Term"
                                value={String(selected.id)}
                                onChange={chooseTerm}
                                options={terms.map((t) => ({ value: String(t.id), label: `${t.label}${t.status === 'open' ? ' (open)' : ''}` }))}
                                placeholder="Choose a term"
                            />
                        </div>

                        {(errors.release || errors.reason) && (
                            <Alert variant="destructive">
                                <CircleAlert aria-hidden />
                                <AlertTitle>Could not do that</AlertTitle>
                                <AlertDescription>{errors.release ?? errors.reason}</AlertDescription>
                            </Alert>
                        )}

                        {loading ? (
                            <div aria-busy="true">
                                <p role="status" className="sr-only">
                                    Loading sections
                                </p>
                                <div aria-hidden className="space-y-4">
                                    <Skeleton className="h-64 w-full motion-reduce:animate-none" />
                                    <Skeleton className="h-64 w-full motion-reduce:animate-none" />
                                </div>
                            </div>
                        ) : sections.length === 0 ? (
                            <EmptyState
                                title="No sections"
                                description="You cannot release results for any section of this term."
                                icon={ClipboardList}
                            />
                        ) : (
                            sections.map((s) => (
                                <SectionCard
                                    key={s.id}
                                    section={s}
                                    termLabel={selected.label}
                                    onRelease={() => setReleasing(s)}
                                    onWithdraw={() => setWithdrawing(s)}
                                    onRetry={() => router.post(`/assessment/releases/${s.release_id}/retry`, {}, { preserveScroll: true })}
                                />
                            ))
                        )}
                    </div>
                )}
            </div>

            {releasing && selected && (
                <ConfirmDialog
                    open
                    onOpenChange={(open) => !open && setReleasing(null)}
                    title={`Release ${releasing.name} results?`}
                    description={`${selected.label}. Results are frozen first, then parents of ${releasing.totals.pupils} pupils can see them. ${releasing.totals.pupils_without_marks} pupils have no marks yet.`}
                    confirmLabel="Release results"
                    cancelLabel="Not yet"
                    onConfirm={() =>
                        new Promise<void>((resolve) =>
                            router.post(
                                '/assessment/releases',
                                { level_term_id: selected.id, section_id: releasing.id },
                                { preserveScroll: true, onFinish: () => resolve() },
                            ),
                        )
                    }
                />
            )}
            {withdrawing && <WithdrawDialog section={withdrawing} onClose={() => setWithdrawing(null)} />}
        </AppLayout>
    );
}
