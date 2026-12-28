import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/dates';
import { type BreadcrumbItem } from '@/types';
import { type CorrectionDetail } from '@/types/assessment';
import { Head, router, usePage } from '@inertiajs/react';
import { CircleAlert, Info, Search } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';

interface Props {
    terms: { id: number; label: string }[];
    selected: { id: number; label: string } | null;
    search: string;
    pupils: { id: number; name: string; admission_number: string | null; class: string }[];
    subjects: { id: number; name: string }[];
    detail: CorrectionDetail | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Correct results', href: '/assessment/corrections' }];

function CorrectionForm({ termId, detail }: { termId: number; detail: CorrectionDetail }) {
    const [values, setValues] = useState<Record<number, string>>(() =>
        Object.fromEntries(detail.cells.map((c) => [c.component_id, c.value === null ? '' : String(c.value)])),
    );
    const [reason, setReason] = useState('');
    const [confirming, setConfirming] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    const changed = detail.cells.filter((c) => values[c.component_id] !== '' && values[c.component_id] !== (c.value === null ? '' : String(c.value)));
    const outOfRange = changed.some((c) => !(Number(values[c.component_id]) >= 0 && Number(values[c.component_id]) <= 100));
    const ready = changed.length > 0 && !outOfRange && reason.trim().length >= 10;

    function submit(e: FormEvent) {
        e.preventDefault();
        if (ready) {
            setConfirming(true);
        }
    }

    return (
        <form noValidate onSubmit={submit} className="space-y-4">
            {(errors.cells || errors.student_id || errors.subject_id) && (
                <Alert variant="destructive">
                    <CircleAlert aria-hidden />
                    <AlertTitle>Could not correct</AlertTitle>
                    <AlertDescription>{errors.cells ?? errors.student_id ?? errors.subject_id}</AlertDescription>
                </Alert>
            )}
            <div className="bg-card rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Mark</TableHead>
                            <TableHead className="text-right">Now</TableHead>
                            <TableHead className="w-32 text-right">New (0 to 100)</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {detail.cells.map((c) => (
                            <TableRow key={c.component_id}>
                                <TableCell className="font-medium">{c.label}</TableCell>
                                <TableCell className="text-right tabular-nums">{c.value ?? 'No mark'}</TableCell>
                                <TableCell className="text-right">
                                    <Input
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={100}
                                        aria-label={`New ${c.label} mark`}
                                        value={values[c.component_id]}
                                        onChange={(e) => setValues({ ...values, [c.component_id]: e.target.value })}
                                        className="ml-auto w-24 text-right max-md:h-11"
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {outOfRange && <p className="text-destructive text-sm">Marks must be numbers between 0 and 100.</p>}
            <FormField
                id="reason"
                label="Reason"
                required
                helper="At least 10 characters. Staff see it in the history; parents never do."
                error={errors.reason}
            >
                {(control) => <Textarea {...control} rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />}
            </FormField>
            <Button type="submit" disabled={!ready} className="max-md:h-11 max-md:w-full">
                Save correction
            </Button>
            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={(open) => !open && setConfirming(false)}
                    title={`Correct ${detail.student.name}?`}
                    description={`${changed.length} mark${changed.length === 1 ? '' : 's'} will change and a new version of the result is saved. Older versions stay in the history.`}
                    confirmLabel="Save correction"
                    cancelLabel="Not yet"
                    onConfirm={() =>
                        new Promise<void>((resolve) =>
                            router.post(
                                '/assessment/corrections',
                                {
                                    level_term_id: termId,
                                    student_id: detail.student.id,
                                    subject_id: detail.subject_id,
                                    reason: reason.trim(),
                                    cells: changed.map((c) => ({
                                        component_id: c.component_id,
                                        value: Number(values[c.component_id]),
                                        version: c.version,
                                    })),
                                },
                                { preserveScroll: true, onFinish: () => resolve() },
                            ),
                        )
                    }
                />
            )}
        </form>
    );
}

export default function CorrectionsIndex({ terms, selected, search, pupils, subjects, detail }: Props) {
    const [loading, setLoading] = useState(false);
    const [q, setQ] = useState(search);
    const studentId = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('student');

    useEffect(() => {
        const stop = router.on('finish', () => setLoading(false));
        return stop;
    }, []);

    function go(query: Record<string, string | number | null>) {
        const clean = Object.fromEntries(Object.entries(query).filter(([, v]) => v !== null && v !== ''));
        router.get('/assessment/corrections', clean as Record<string, string>, { preserveState: true, onStart: () => setLoading(true) });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Correct results" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Correct results"
                    description="Fix a mark after results are released. Each correction saves a new version of the result with your reason; older versions stay."
                />

                {selected === null ? (
                    <EmptyState title="Nothing to correct" description="No section you can correct has released results yet." icon={Info} />
                ) : (
                    <>
                        <div className="grid max-w-3xl gap-4 md:grid-cols-2">
                            <SelectField
                                id="level_term"
                                label="Term"
                                value={String(selected.id)}
                                onChange={(id) => go({ level_term: id })}
                                options={terms.map((t) => ({ value: String(t.id), label: t.label }))}
                                placeholder="Choose a term"
                            />
                            <form
                                className="flex items-end gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    go({ level_term: selected.id, q });
                                }}
                            >
                                <div className="flex-1">
                                    <FormField id="q" label="Find a pupil" helper="Name or admission number">
                                        {(control) => <Input {...control} value={q} onChange={(e) => setQ(e.target.value)} className="max-md:h-11" />}
                                    </FormField>
                                </div>
                                <Button type="submit" variant="outline" className="max-md:h-11" aria-label="Search">
                                    <Search aria-hidden />
                                </Button>
                            </form>
                        </div>

                        {loading ? (
                            <div aria-busy="true">
                                <p role="status" className="sr-only">
                                    Loading
                                </p>
                                <div aria-hidden className="space-y-4">
                                    <Skeleton className="h-24 w-full motion-reduce:animate-none" />
                                    <Skeleton className="h-64 w-full motion-reduce:animate-none" />
                                </div>
                            </div>
                        ) : (
                            <>
                                {search.length >= 2 && pupils.length === 0 && (
                                    <EmptyState
                                        title="No pupil found"
                                        description="Check the spelling, or search by admission number. Only pupils in released sections you can correct appear."
                                        icon={Search}
                                    />
                                )}
                                {pupils.length > 0 && (
                                    <ul className="bg-card max-w-3xl divide-y rounded-xl border" aria-label="Pupils found">
                                        {pupils.map((p) => (
                                            <li key={p.id}>
                                                <button
                                                    type="button"
                                                    className="hover:bg-muted flex w-full flex-col items-start gap-0.5 p-3 text-left max-md:min-h-11"
                                                    onClick={() => go({ level_term: selected.id, q: search, student: p.id })}
                                                >
                                                    <span className="font-medium">{p.name}</span>
                                                    <span className="text-muted-foreground text-sm">
                                                        {p.class}
                                                        {p.admission_number ? `, ${p.admission_number}` : ''}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {subjects.length > 0 && (
                                    <div className="max-w-3xl">
                                        <SelectField
                                            id="subject"
                                            label="Subject"
                                            value={detail ? String(detail.subject_id) : ''}
                                            onChange={(id) => go({ level_term: selected.id, q: search, student: studentId, subject: id })}
                                            options={subjects.map((s) => ({ value: String(s.id), label: s.name }))}
                                            placeholder="Choose a subject"
                                        />
                                    </div>
                                )}
                                {detail && (
                                    <div className="grid gap-6 lg:grid-cols-2">
                                        <Card>
                                            <CardHeader>
                                                <CardTitle className="text-lg">{detail.student.name}</CardTitle>
                                                <CardDescription>
                                                    {detail.student.class}
                                                    {detail.latest
                                                        ? `. Latest result: ${detail.latest.final ?? 'none'}${detail.latest.grade ? `, ${detail.latest.grade}` : ''} (version ${detail.latest.version})`
                                                        : '. No frozen result yet'}
                                                </CardDescription>
                                            </CardHeader>
                                            <CardContent>
                                                <CorrectionForm
                                                    key={detail.cells.map((c) => `${c.component_id}:${c.version}`).join(',') + detail.history.length}
                                                    termId={selected.id}
                                                    detail={detail}
                                                />
                                            </CardContent>
                                        </Card>
                                        <Card>
                                            <CardHeader>
                                                <CardTitle className="text-lg">History</CardTitle>
                                                <CardDescription>Newest first. Parents see only the latest version.</CardDescription>
                                            </CardHeader>
                                            <CardContent>
                                                {detail.history.length === 0 ? (
                                                    <EmptyState title="No versions yet" description="This result has not been frozen." icon={Info} />
                                                ) : (
                                                    <ol className="space-y-3">
                                                        {detail.history.map((h) => (
                                                            <li key={h.version} className="bg-card rounded-xl border p-3 text-sm">
                                                                <p className="font-medium">
                                                                    Version {h.version}: {h.final ?? 'none'}
                                                                    {h.grade ? `, ${h.grade}` : ''}
                                                                </p>
                                                                <p className="text-muted-foreground">
                                                                    {h.at ? formatDateTime(h.at) : ''}
                                                                    {h.by ? `, ${h.by}` : h.version === 1 ? ', at release' : ''}
                                                                </p>
                                                                {h.reason && <p className="mt-1">{h.reason}</p>}
                                                                {h.changes.length > 0 && (
                                                                    <ul className="text-muted-foreground mt-1">
                                                                        {h.changes.map((c) => (
                                                                            <li key={c.component_id}>
                                                                                {c.label}: {c.old ?? 'no mark'} to {c.new}
                                                                            </li>
                                                                        ))}
                                                                    </ul>
                                                                )}
                                                            </li>
                                                        ))}
                                                    </ol>
                                                )}
                                            </CardContent>
                                        </Card>
                                    </div>
                                )}
                                {!detail && pupils.length === 0 && search.length < 2 && (
                                    <p className="text-muted-foreground flex items-start gap-2 text-sm">
                                        <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
                                        Search for a pupil to see their marks and the history of their result.
                                    </p>
                                )}
                            </>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
