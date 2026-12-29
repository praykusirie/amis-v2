import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { type Column, DataTable } from '@/components/data-table/data-table';
import { InlineSpinner } from '@/components/inline-spinner';
import { ListCard } from '@/components/list-card';
import { QuickChips } from '@/components/quick-chips';
import { ApprovalBar } from '@/components/reports/approval-bar';
import { CardTermDialog } from '@/components/reports/card-term-dialog';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import { CARD_PILL } from '@/lib/report-approval';
import { canRetryRun, runPercent } from '@/lib/report-run';
import { type ClassRun, type PupilCardState, type RunPupil } from '@/types/report-cards';
import { router } from '@inertiajs/react';
import { CircleAlert, Download, Eye, FileText, Layers, Lock, LockOpen, RotateCcw, Users } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface Props {
    run: ClassRun;
    classId: number;
    termId: number;
    /** True while the page is fetching a new class or term: rows show as a skeleton. */
    loading: boolean;
    onOpenPupil: (studentId: number) => void;
}

/** The class page of Reports > Report cards: term gate, toolbar, progress of the latest run, and one row per pupil. */
export function ClassRunPanel({ run, classId, termId, loading, onOpenPupil }: Props) {
    const { batch, counts } = run;
    const [chip, setChip] = useState<'all' | PupilCardState>('all');
    const [busy, setBusy] = useState(false);
    const [section, setSection] = useState(false);
    const [termDialog, setTermDialog] = useState(false);

    // A run in the queue changes by itself: ask for its state every 3 seconds until it ends.
    const active = batch?.active ?? false;
    useEffect(() => {
        if (!active) return;
        let waiting = false;
        // One request at a time: a slow server never gets a pile of reloads, and a failed poll just tries again at the next tick.
        const id = window.setInterval(() => {
            if (waiting) return;
            waiting = true;
            router.reload({ only: ['run'], onFinish: () => (waiting = false) });
        }, 3000);
        return () => window.clearInterval(id);
    }, [active]);

    const canRetry = canRetryRun(batch, run.can_generate);
    const generateWhy = !run.term_open
        ? 'Cards are not open for this term.'
        : !run.can_generate
          ? 'You may not make cards for this class.'
          : active && !batch?.stale
            ? 'A run is going on for this class.'
            : null;

    function post(url: string, data: Record<string, string | number> = {}) {
        router.post(url, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    }
    const generate = (scope?: 'section') => post('/reports/cards/batches', { class_id: classId, term_id: termId, ...(scope ? { scope } : {}) });

    // Counted from the rows themselves: the server's `ready` count also holds approved, published and re-approval pupils.
    const by = useMemo(() => {
        const n = (s: PupilCardState) => run.pupils.filter((p) => p.state === s).length;
        return {
            none: n('none'),
            generating: n('generating'),
            ready: n('ready'),
            draft: n('draft'),
            approved: n('approved'),
            published: n('published'),
            reapproval: n('reapproval'),
            failed: n('failed'),
        };
    }, [run.pupils]);
    const rows = useMemo(() => (chip === 'all' ? run.pupils : run.pupils.filter((p) => p.state === chip)), [run.pupils, chip]);
    const columns: Column<RunPupil>[] = [
        {
            id: 'name',
            header: 'Pupil',
            cell: (p) => (
                <div>
                    <p className="font-medium">{p.name}</p>
                    <p className="text-muted-foreground text-xs">{p.admission}</p>
                </div>
            ),
        },
        {
            id: 'state',
            header: 'Card',
            cell: (p) => (
                <div className="space-y-1">
                    <StatusPill variant={CARD_PILL[p.state].variant}>{CARD_PILL[p.state].label}</StatusPill>
                    {p.problem && <p className="text-destructive text-xs">{p.problem}</p>}
                </div>
            ),
        },
    ];
    const pct = batch ? runPercent(batch) : 0;

    return (
        <div className="space-y-4">
            {!run.term_open && (
                <Alert>
                    <Lock aria-hidden />
                    <AlertTitle>Cards are not open for {run.section.name} this term</AlertTitle>
                    <AlertDescription>
                        <p>You can look at this page, but no card can be made until an administrator opens the term for cards.</p>
                        {run.can_manage_term && (
                            <Button variant="outline" onClick={() => setTermDialog(true)} className="mt-3 max-md:h-11">
                                <LockOpen aria-hidden /> Open cards for this term
                            </Button>
                        )}
                    </AlertDescription>
                </Alert>
            )}
            {run.term_open && run.can_manage_term && (
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p className="text-muted-foreground">
                        Cards are open for {run.section.name}.{run.term_reason ? ` Reason: ${run.term_reason}` : ''}
                    </p>
                    <Button variant="outline" onClick={() => setTermDialog(true)} className="max-md:h-11">
                        <Lock aria-hidden /> Close cards
                    </Button>
                </div>
            )}
            {run.can_manage_term && (
                <CardTermDialog
                    open={termDialog}
                    onOpenChange={setTermDialog}
                    termId={termId}
                    sectionId={run.section.id}
                    sectionName={run.section.name}
                    mode={run.term_open ? 'closed' : 'open'}
                />
            )}

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Pupils" value={counts.total} icon={Users} hint="Enrolled in this class" />
                <StatCard label="Ready" value={by.ready} icon={FileText} tone="success" hint="Made from released results, not yet approved" />
                <StatCard label="Draft" value={counts.draft} icon={FileText} tone="warning" hint="Results not released yet" />
                <StatCard
                    label="Failed"
                    value={counts.failed}
                    icon={CircleAlert}
                    tone={counts.failed > 0 ? 'warning' : 'info'}
                    hint="Can be tried again"
                />
            </div>

            <ActionError errorKey="batch" title="Could not do that" />

            {batch && (
                <Card aria-busy={active}>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            Latest run
                            <StatusPill variant={batch.status === 'done' ? 'success' : batch.status === 'failed' ? 'error' : 'pending'}>
                                {batch.status === 'queued'
                                    ? 'Waiting to start'
                                    : batch.status === 'running'
                                      ? 'Running'
                                      : batch.status === 'done'
                                        ? 'Finished'
                                        : batch.status === 'failed'
                                          ? 'Stopped'
                                          : 'Cancelled'}
                            </StatusPill>
                        </CardTitle>
                        <CardDescription>
                            {active
                                ? 'You may leave this page and come back. The cards are made in the background.'
                                : 'Made in the background. A finished run keeps its zip for 7 days.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <p role="status" className="sr-only">
                            Run{' '}
                            {batch.status === 'queued'
                                ? 'waiting to start'
                                : batch.status === 'running'
                                  ? 'running'
                                  : batch.status === 'done'
                                    ? 'finished'
                                    : 'stopped'}
                        </p>
                        <Progress value={pct} aria-label="Cards made" />
                        <p className="text-sm">
                            {batch.done + batch.failed} of {batch.total} cards handled, {batch.done} made
                            {batch.failed > 0 ? `, ${batch.failed} failed` : ''}.
                            <span className="text-muted-foreground"> Last updated {batch.updated}.</span>
                        </p>
                        {batch.stale && (
                            <p className="text-warning text-sm">This run has not moved for 10 minutes. Press Retry failed to start it again.</p>
                        )}
                        {batch.status === 'failed' && (
                            <Alert variant="destructive">
                                <CircleAlert aria-hidden />
                                <AlertTitle>The run stopped</AlertTitle>
                                <AlertDescription>
                                    <p>{batch.problem ?? 'The run stopped unexpectedly.'}</p>
                                    {canRetry && (
                                        <Button
                                            variant="outline"
                                            onClick={() => post(`/reports/cards/batches/${batch.uuid}/retry`)}
                                            disabled={busy}
                                            className="mt-3 max-md:h-11"
                                        >
                                            <RotateCcw aria-hidden /> Try again
                                        </Button>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}
                        {batch.zip_ready && (
                            <p className="text-sm">
                                The zip holds {batch.zip_files} card{batch.zip_files === 1 ? '' : 's'}
                                {batch.zip_drafts > 0
                                    ? `, ${batch.zip_drafts} of them marked DRAFT (file names start with DRAFT_), so none goes to parents by mistake`
                                    : ''}
                                . It is kept until {batch.zip_expires}.
                            </p>
                        )}
                        {batch.status === 'done' && !batch.zip_ready && batch.zip_files > 0 && (
                            <p className="text-muted-foreground text-sm">The zip has expired. Make the cards again to get a new one.</p>
                        )}
                    </CardContent>
                </Card>
            )}

            <ListCard
                toolbar={
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Class actions">
                            <Button
                                onClick={() => generate()}
                                disabled={busy || generateWhy !== null}
                                aria-describedby="generate-why"
                                className="max-md:h-11"
                            >
                                {busy ? (
                                    <InlineSpinner label="Starting" />
                                ) : (
                                    <>
                                        <FileText aria-hidden /> Generate cards
                                    </>
                                )}
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => batch && post(`/reports/cards/batches/${batch.uuid}/retry`)}
                                disabled={busy || !canRetry}
                                aria-describedby="generate-why"
                                className="max-md:h-11"
                            >
                                <RotateCcw aria-hidden /> Retry failed
                            </Button>
                            {batch?.zip_ready ? (
                                <Button variant="outline" asChild className="max-md:h-11">
                                    <a href={`/reports/cards/batches/${batch.uuid}/zip`}>
                                        <Download aria-hidden /> Download zip
                                    </a>
                                </Button>
                            ) : (
                                <Button variant="outline" disabled aria-describedby="generate-why" className="max-md:h-11">
                                    <Download aria-hidden /> Download zip
                                </Button>
                            )}
                            {run.can_section && (
                                <Button variant="outline" onClick={() => setSection(true)} disabled={busy || !run.term_open} className="max-md:h-11">
                                    <Layers aria-hidden /> Whole section
                                </Button>
                            )}
                        </div>
                        <p id="generate-why" className="text-muted-foreground text-xs">
                            {generateWhy ?? 'A new version of a card is made only when something printed has changed.'}
                            {!canRetry && ' Retry failed is available when a finished run has failed cards.'}
                            {!batch?.zip_ready && ' The zip can be downloaded when a run has finished.'}
                        </p>
                        <ApprovalBar run={run} classId={classId} termId={termId} />
                    </div>
                }
                chips={
                    <QuickChips
                        label="Filter pupils by card"
                        value={chip}
                        onChange={(k) => setChip(k as 'all' | PupilCardState)}
                        chips={[
                            { key: 'all', label: 'All', count: counts.total },
                            { key: 'none', label: 'No card', count: by.none },
                            { key: 'generating', label: 'Generating', count: by.generating },
                            { key: 'ready', label: 'Ready', count: by.ready },
                            { key: 'draft', label: 'Draft', count: by.draft },
                            { key: 'approved', label: 'Approved', count: by.approved },
                            { key: 'published', label: 'Published', count: by.published },
                            { key: 'reapproval', label: 'Needs re-approval', count: by.reapproval },
                            { key: 'failed', label: 'Failed', count: by.failed },
                        ]}
                    />
                }
                footer={
                    <span>
                        {rows.length} of {counts.total} pupils
                    </span>
                }
            >
                <DataTable<RunPupil>
                    flush
                    caption="Pupils and their cards"
                    columns={columns}
                    rows={loading ? undefined : rows}
                    getRowKey={(p) => p.id}
                    busy={active}
                    actions={(p) => (
                        <Button variant="ghost" onClick={() => onOpenPupil(p.id)} className="max-md:h-11">
                            <Eye aria-hidden /> View card
                        </Button>
                    )}
                    mobileCard={(p) => (
                        <div className="space-y-2 p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="font-medium">{p.name}</p>
                                    <p className="text-muted-foreground text-xs">{p.admission}</p>
                                </div>
                                <StatusPill variant={CARD_PILL[p.state].variant}>{CARD_PILL[p.state].label}</StatusPill>
                            </div>
                            {p.problem && <p className="text-destructive text-xs">{p.problem}</p>}
                            <Button variant="ghost" onClick={() => onOpenPupil(p.id)} className="h-11">
                                <Eye aria-hidden /> View card
                            </Button>
                        </div>
                    )}
                    empty={
                        chip === 'all'
                            ? { title: 'No pupils in this class', description: 'Enrol pupils in this class for the year to make their cards.' }
                            : { title: 'No pupils match', onClearFilters: () => setChip('all') }
                    }
                />
            </ListCard>

            <ConfirmDialog
                open={section}
                onOpenChange={setSection}
                title={`Make cards for all of ${run.section.name}?`}
                description="One run starts for every class of the section, each with its own zip. Cards that have not changed are not made again."
                confirmLabel="Start the runs"
                cancelLabel="Not now"
                onConfirm={() => generate('section')}
            />
        </div>
    );
}
