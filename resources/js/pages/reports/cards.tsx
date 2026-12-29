import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { ClassRunPanel } from '@/components/reports/class-run';
import { TableSkeleton } from '@/components/skeletons';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { nextInFlight, skeletonVisible } from '@/lib/own-visit';
import { type BreadcrumbItem } from '@/types';
import { type CardsProps } from '@/types/report-cards';
import { Deferred, Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Report cards', href: '/reports/cards' }];

const SELECT =
    'border-input bg-background focus-visible:ring-ring h-11 w-full rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none';

export default function Cards({ classes, terms, students, selected, card, run }: CardsProps) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [busy, setBusy] = useState(false);
    const [inFlight, setInFlight] = useState(0);
    const working = card?.state === 'queued' || card?.state === 'rendering';

    // While the PDF is being drawn, ask for the card state every two seconds.
    useEffect(() => {
        if (!working) return;
        const id = window.setInterval(() => router.reload({ only: ['card'] }), 2000);
        return () => window.clearInterval(id);
    }, [working]);

    function choose(next: Partial<typeof selected>) {
        const query = { ...selected, ...next };
        router.get('/reports/cards', Object.fromEntries(Object.entries(query).filter(([, v]) => v)), {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setInFlight((n) => nextInFlight(n, 'start')),
            onFinish: () => setInFlight((n) => nextInFlight(n, 'finish')),
        });
    }

    function prepare() {
        setBusy(true);
        router.post(
            '/reports/cards',
            { student_id: selected.student_id, term_id: selected.term_id },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Report cards" />
            <div className="space-y-4 px-4 py-6 sm:px-6">
                <PageHeader
                    title="Report cards"
                    description="Make the cards of a whole class and download them as one zip, or look at one card at a time. A card made before the results are released carries a DRAFT mark and cannot be approved."
                />
                {classes.length === 0 ? (
                    <EmptyState
                        title="No classes to show"
                        description="Report cards need the whole class in your access: a homeroom teacher, a head, a deputy or an administrator."
                    />
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>Choose a class</CardTitle>
                            <CardDescription>Class, then term. Pick a pupil to look at one card.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 md:grid-cols-3">
                            <FormField id="class_id" label="Class">
                                <select
                                    id="class_id"
                                    className={SELECT}
                                    value={selected.class_id ?? ''}
                                    onChange={(e) => choose({ class_id: Number(e.target.value) || null, student_id: null })}
                                >
                                    <option value="">Choose a class</option>
                                    {classes.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} ({c.section})
                                        </option>
                                    ))}
                                </select>
                            </FormField>
                            <FormField id="term_id" label="Term">
                                <select
                                    id="term_id"
                                    className={SELECT}
                                    value={selected.term_id ?? ''}
                                    onChange={(e) => choose({ term_id: Number(e.target.value) || null, student_id: null })}
                                >
                                    <option value="">Choose a term</option>
                                    {terms.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                            </FormField>
                            <FormField id="student_id" label="Pupil">
                                <select
                                    id="student_id"
                                    className={SELECT}
                                    value={selected.student_id ?? ''}
                                    disabled={students.length === 0}
                                    onChange={(e) => choose({ student_id: Number(e.target.value) || null })}
                                >
                                    <option value="">{students.length === 0 ? 'Choose a class and a term first' : 'Choose a pupil'}</option>
                                    {students.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                            </FormField>
                        </CardContent>
                    </Card>
                )}

                {selected.class_id && selected.term_id && (
                    <Deferred data="run" fallback={<TableSkeleton columns={['Pupil', 'Card']} label="Loading the class" />}>
                        {run && (
                            <ClassRunPanel
                                run={run}
                                classId={selected.class_id}
                                termId={selected.term_id}
                                loading={skeletonVisible(inFlight)}
                                onOpenPupil={(id) => choose({ student_id: id })}
                            />
                        )}
                    </Deferred>
                )}

                {selected.student_id && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Card</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {errors.card && (
                                <p role="alert" className="text-destructive text-sm">
                                    {errors.card}
                                </p>
                            )}
                            {card ? (
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="text-sm">
                                        Version {card.version} on the {card.template} layout, dated {card.printed_on}
                                    </span>
                                    {card.provisional && <StatusPill variant="inactive">DRAFT, results not released</StatusPill>}
                                    {working && <InlineSpinner label="Drawing the PDF" />}
                                    {card.state === 'ready' && (
                                        <Button asChild className="max-md:h-11">
                                            <a href={`/reports/cards/${card.id}/pdf`}>Download PDF</a>
                                        </Button>
                                    )}
                                    {card.state === 'failed' && (
                                        <p role="alert" className="text-destructive text-sm">
                                            {card.problem}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">No card has been prepared for this pupil and term yet.</p>
                            )}
                            <Button
                                onClick={prepare}
                                disabled={busy || working || run?.term_open === false}
                                aria-describedby={run?.term_open === false ? 'prepare-why' : undefined}
                                className="max-md:h-11"
                            >
                                {busy ? <InlineSpinner label="Preparing" /> : card ? 'Prepare again' : 'Prepare the card'}
                            </Button>
                            <p id="prepare-why" className="text-muted-foreground text-xs">
                                {run?.term_open === false
                                    ? 'Cards are not open for this term, so no card can be prepared.'
                                    : 'A new version is made only when something printed has changed.'}
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
