import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleSlash, FileSpreadsheet, RefreshCw, Trash2, TriangleAlert, Upload } from 'lucide-react';
import { useState } from 'react';

type RowType = 'teaching' | 'assessment' | 'break' | 'holiday';

interface PreviewRow {
    id: number;
    line: number;
    status: 'new' | 'skipped' | 'error' | 'duplicate';
    week_no: number | null;
    day_no: number;
    row_type: RowType;
    suggested: boolean;
    topic: string;
    messages: { level: 'error' | 'warning' | 'info'; text: string }[];
}

interface Props {
    import: { id: number };
    pair: { class_id: number; subject_id: number; term_id: number; class: string; subject: string; term: string };
    daily: boolean;
    headers: string[];
    fields: Record<string, string>;
    mapping: Record<string, number | null>;
    fill: { fill_week: boolean; fill_day: boolean; fill_text: boolean };
    mapping_error: string | null;
    rows: PreviewRow[];
}

const STATUS: Record<PreviewRow['status'], { variant: StatusVariant; label: string }> = {
    new: { variant: 'success', label: 'Will import' },
    skipped: { variant: 'inactive', label: 'Left as it is' },
    error: { variant: 'error', label: 'Problem' },
    duplicate: { variant: 'error', label: 'Duplicate' },
};

const TYPES: { value: RowType; label: string }[] = [
    { value: 'teaching', label: 'Teaching' },
    { value: 'assessment', label: 'Assessment' },
    { value: 'break', label: 'Break' },
    { value: 'holiday', label: 'Holiday' },
];

const LEVEL_PREFIX = { error: 'Problem: ', warning: 'Warning: ', info: '' } as const;
const NONE = '__none__';
const DAY = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'];

/** Step 2 of 3: check the columns, read the preview, then import. Nothing is written to the scheme until "Import". */
export default function SchemeImportPreview({
    import: imp,
    pair,
    daily,
    headers,
    fields,
    mapping: initial,
    fill: initialFill,
    mapping_error,
    rows,
}: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [mapping, setMapping] = useState<Record<string, number | null>>(initial);
    const [fill, setFill] = useState(initialFill);
    const [types, setTypes] = useState<Record<number, RowType>>(Object.fromEntries(rows.map((r) => [r.id, r.row_type])));
    const [discarding, setDiscarding] = useState(false);
    const back = `/planning/schemes/${pair.class_id}/${pair.subject_id}?term=${pair.term_id}`;
    const base = `/planning/import/${imp.id}`;
    const n = (s: PreviewRow['status'][]) => rows.filter((r) => s.includes(r.status)).length;
    const warnings = rows.filter((r) => r.messages.some((m) => m.level === 'warning')).length;
    const importable = n(['new']);

    const refresh = () => router.post(`${base}/map`, { mapping, ...fill }, { preserveScroll: true });
    const commit = () =>
        router.post(`${base}/commit`, { types: Object.fromEntries(rows.filter((r) => r.status === 'new').map((r) => [r.id, types[r.id]])) });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Schemes of work', href: '/planning' },
        { title: `${pair.class}, ${pair.subject}`, href: back },
        { title: 'Upload preview', href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Upload preview" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Check before importing"
                    description={`${pair.class}, ${pair.subject}, ${pair.term}. Rows are added as drafts. Rows that already have text, or are submitted, approved, returned or a holiday, are never changed.`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" className="max-md:h-11" onClick={() => setDiscarding(true)}>
                                <Trash2 aria-hidden /> Discard upload
                            </Button>
                            <Button className="max-md:h-11" onClick={commit} disabled={importable === 0 || mapping_error !== null}>
                                <Upload aria-hidden /> Import {importable} {importable === 1 ? 'row' : 'rows'}
                            </Button>
                        </div>
                    }
                />

                {(errors.import || errors.week) && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {errors.import ?? errors.week}
                    </p>
                )}

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Will import" value={importable} icon={CheckCircle2} tone="success" />
                    <StatCard label="Left as they are" value={n(['skipped'])} icon={CircleSlash} tone="info" />
                    <StatCard label="Problems" value={n(['error', 'duplicate'])} icon={TriangleAlert} tone="brand" />
                    <StatCard label="Warnings" value={warnings} icon={FileSpreadsheet} tone="warning" />
                </div>

                <section aria-labelledby="map-title" className="bg-card mb-6 rounded-xl border p-5">
                    <h2 id="map-title" className="mb-1 text-base font-semibold">
                        Columns
                    </h2>
                    <p className="text-muted-foreground mb-4 text-sm">
                        We matched your column names. Change any that are wrong, then update the preview.
                    </p>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {Object.entries(fields)
                            .filter(([key]) => daily || key !== 'day')
                            .map(([key, label]) => (
                                <FormField
                                    key={key}
                                    id={`map-${key}`}
                                    label={label}
                                    error={key === 'week' || key === 'day' ? (mapping_error ?? undefined) : undefined}
                                >
                                    {(control) => (
                                        <Select
                                            value={mapping[key] === null || mapping[key] === undefined ? NONE : String(mapping[key])}
                                            onValueChange={(v) => setMapping({ ...mapping, [key]: v === NONE ? null : Number(v) })}
                                        >
                                            <SelectTrigger {...control} className="w-full max-md:h-11">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE}>(none)</SelectItem>
                                                {headers.map((h, i) => (
                                                    <SelectItem key={i} value={String(i)}>
                                                        {h || `Column ${i + 1}`}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    )}
                                </FormField>
                            ))}
                    </div>
                    <div className="mt-5 space-y-3">
                        <p className="text-muted-foreground text-sm">
                            A merged cell in Excel holds its value only in its first row; the rows below read as empty. These switches copy the value
                            from the row above.
                        </p>
                        {(
                            [
                                ['fill_week', 'Fill empty Week cells from the row above', true],
                                ['fill_day', 'Fill empty Day cells from the row above', daily],
                                ['fill_text', 'Fill empty Topic and other text cells from the row above', true],
                            ] as const
                        )
                            .filter(([, , show]) => show)
                            .map(([key, label]) => (
                                <div key={key} className="flex min-h-11 items-center gap-3">
                                    <Switch id={key} checked={fill[key]} onCheckedChange={(v) => setFill({ ...fill, [key]: v })} />
                                    <Label htmlFor={key}>{label}</Label>
                                </div>
                            ))}
                    </div>
                    <Button variant="outline" className="mt-4 max-md:h-11" onClick={refresh}>
                        <RefreshCw aria-hidden /> Update preview
                    </Button>
                </section>

                <ListCard>
                    {rows.length === 0 ? (
                        <EmptyState
                            icon={FileSpreadsheet}
                            title="No rows to show"
                            description={mapping_error ?? 'The file has no rows below the column names.'}
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <caption className="sr-only">Rows found in the file</caption>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>File row</TableHead>
                                        <TableHead>{daily ? 'Week and day' : 'Week'}</TableHead>
                                        <TableHead>Topic</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Result</TableHead>
                                        <TableHead>Notes</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((r) => (
                                        <TableRow key={r.id}>
                                            <TableCell>{r.line}</TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                {r.week_no ?? '-'}
                                                {daily && r.day_no > 0 ? `, ${DAY[r.day_no]}` : ''}
                                            </TableCell>
                                            <TableCell className="max-w-64 min-w-40 whitespace-normal">
                                                {r.topic || <span className="text-muted-foreground">-</span>}
                                            </TableCell>
                                            <TableCell>
                                                {r.status === 'new' ? (
                                                    <div className="space-y-1">
                                                        <Select
                                                            value={types[r.id]}
                                                            onValueChange={(v) => setTypes({ ...types, [r.id]: v as RowType })}
                                                        >
                                                            <SelectTrigger className="w-36 max-md:h-11" aria-label={`Type of file row ${r.line}`}>
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {TYPES.map((t) => (
                                                                    <SelectItem key={t.value} value={t.value}>
                                                                        {t.label}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                        {r.suggested && (
                                                            <span className="text-muted-foreground block text-xs">Suggested from the topic</span>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground text-sm">
                                                        {TYPES.find((t) => t.value === r.row_type)?.label}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <StatusPill variant={STATUS[r.status].variant}>{STATUS[r.status].label}</StatusPill>
                                            </TableCell>
                                            <TableCell className="min-w-48 whitespace-normal">
                                                <ul className="space-y-1 text-sm">
                                                    {r.messages.map((m, i) => (
                                                        <li
                                                            key={i}
                                                            className={
                                                                m.level === 'error'
                                                                    ? 'text-destructive'
                                                                    : m.level === 'warning'
                                                                      ? 'text-warning'
                                                                      : 'text-muted-foreground'
                                                            }
                                                        >
                                                            {LEVEL_PREFIX[m.level]}
                                                            {m.text}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </ListCard>
            </div>

            <ConfirmDialog
                open={discarding}
                onOpenChange={setDiscarding}
                title="Discard this upload?"
                description="The uploaded file is deleted and nothing is added to the scheme."
                confirmLabel="Discard upload"
                cancelLabel="Keep it"
                destructive
                onConfirm={() => router.delete(base)}
            />
        </AppLayout>
    );
}
