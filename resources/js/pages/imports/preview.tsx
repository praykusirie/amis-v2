import { ConfirmDialog } from '@/components/confirm-dialog';
import { ErrorState } from '@/components/error-state';
import { ImportStatusPanel } from '@/components/imports/import-status-panel';
import { ImportStepper } from '@/components/imports/import-stepper';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useImportStatus } from '@/hooks/use-import-status';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { Head, router } from '@inertiajs/react';
import { AlertTriangle, Download, XCircle } from 'lucide-react';
import { useState } from 'react';

interface ImportRow {
    id: number;
    row_number: number;
    status: string;
    messages: Array<{ level: string; text: string }>;
    payload: Record<string, unknown> | null;
}

interface ImportData {
    id: number;
    type: string;
    status: string;
    totals: Record<string, number> | null;
    original_filename: string;
    options: Record<string, unknown> | null;
}

interface Props {
    import: ImportData;
    rows: ImportRow[];
}

const ROW_PILL: Record<string, { variant: StatusVariant; label: string }> = {
    new: { variant: 'success', label: 'New' },
    update: { variant: 'pending', label: 'Update' },
    duplicate: { variant: 'warning', label: 'Duplicate' },
    skipped: { variant: 'inactive', label: 'Skipped' },
    error: { variant: 'error', label: 'Error' },
    committed: { variant: 'success', label: 'Imported' },
};

const TOTAL_LABELS: Record<string, string> = {
    new: 'New',
    update: 'Updated',
    updated: 'Updated',
    duplicate: 'Duplicates',
    skipped: 'Skipped',
    error: 'Errors',
    errors: 'Errors',
};

const NOUN: Record<string, [string, string]> = {
    staff: ['staff member', 'staff members'],
    teaching_load: ['teaching assignment', 'teaching assignments'],
    students: ['student', 'students'],
};

function str(v: unknown): string {
    return typeof v === 'string' ? v : '';
}

function StudentCols({ row }: { row: ImportRow }) {
    return (
        <>
            <TableCell>{str(row.payload?.admission_number) || '—'}</TableCell>
            <TableCell>{[str(row.payload?.first_name), str(row.payload?.last_name)].filter(Boolean).join(' ') || '—'}</TableCell>
        </>
    );
}

function StaffCols({ row }: { row: ImportRow }) {
    const roles = Array.isArray(row.payload?.roles) ? (row.payload.roles as string[]).join(', ') : '—';
    return (
        <>
            <TableCell>{str(row.payload?.email) || '—'}</TableCell>
            <TableCell>{str(row.payload?.full_name) || '—'}</TableCell>
            <TableCell>{roles}</TableCell>
        </>
    );
}

function TeachingLoadCols({ row }: { row: ImportRow }) {
    return (
        <>
            <TableCell>{str(row.payload?.teacher_name) || '—'}</TableCell>
            <TableCell>{str(row.payload?.subject_name) || '—'}</TableCell>
            <TableCell>{str(row.payload?.class_name) || '—'}</TableCell>
        </>
    );
}

function ColumnHeaders({ type }: { type: string }) {
    if (type === 'staff') {
        return (
            <>
                <TableHead>Email</TableHead>
                <TableHead>Name</TableHead>
                <TableHead>Role(s)</TableHead>
            </>
        );
    }
    if (type === 'teaching_load') {
        return (
            <>
                <TableHead>Teacher</TableHead>
                <TableHead>Subject</TableHead>
                <TableHead>Class</TableHead>
            </>
        );
    }
    return (
        <>
            <TableHead>Admission #</TableHead>
            <TableHead>Name</TableHead>
        </>
    );
}

function RowCols({ type, row }: { type: string; row: ImportRow }) {
    if (type === 'staff') return <StaffCols row={row} />;
    if (type === 'teaching_load') return <TeachingLoadCols row={row} />;
    return <StudentCols row={row} />;
}

function commitLabel(type: string): string {
    if (type === 'staff') return 'Create / update staff';
    if (type === 'teaching_load') return 'Create assignments';
    return 'Create students';
}

export default function ImportPreview({ import: imp, rows: initialRows }: Props) {
    const {
        status: importStatus,
        totals,
        updated,
        done,
    } = useImportStatus(
        route('imports.status', imp.id),
        { status: imp.status, totals: imp.totals },
        (s) => s.status === 'ready' && router.reload({ only: ['import', 'rows'] }),
    );
    const [filter, setFilter] = useState<string>('all');
    const [confirming, setConfirming] = useState(false);

    const committable = initialRows.filter((r) => r.status === 'new' || r.status === 'update').length;
    const errorCount = initialRows.filter((r) => r.status === 'error').length;
    const [one, many] = NOUN[imp.type] ?? NOUN.students;
    const noun = committable === 1 ? one : many;

    const filtered =
        filter === 'all'
            ? initialRows
            : filter === 'committable'
              ? initialRows.filter((r) => r.status === 'new' || r.status === 'update')
              : filter === 'errors'
                ? initialRows.filter((r) => r.status === 'error')
                : initialRows.filter((r) => r.status === 'duplicate');

    const checking = !done;
    const failed = importStatus === 'failed' || importStatus === 'cancelled';
    const importLabel = `Import ${committable} ${noun}`;
    const why = checking
        ? 'The file is still being checked.'
        : failed
          ? 'This import did not finish checking.'
          : committable === 0
            ? 'There are no valid rows to import.'
            : null;

    return (
        <AppSidebarLayout
            breadcrumbs={[
                { title: 'Import Students', href: route('imports.students.create') },
                { title: 'Preview', href: route('imports.show', imp.id) },
            ]}
        >
            <Head title="Review import" />
            <div className="mx-auto max-w-6xl space-y-6 p-4 sm:p-6">
                <ImportStepper current={checking ? 'Check' : 'Review'} />
                <PageHeader
                    title="Review import"
                    description={imp.original_filename}
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild className="max-md:h-11">
                                <a href={route('imports.export-errors', imp.id)}>
                                    <Download aria-hidden="true" />
                                    Download error report
                                </a>
                            </Button>
                            <Button
                                onClick={() => setConfirming(true)}
                                disabled={!!why || importStatus !== 'ready'}
                                aria-describedby="import-why"
                                className="max-md:h-11"
                            >
                                {importLabel}
                            </Button>
                        </div>
                    }
                />
                {why && (
                    <p id="import-why" className="text-muted-foreground -mt-4 text-sm">
                        {why}
                    </p>
                )}

                {checking && (
                    <ImportStatusPanel
                        title="Checking your file"
                        counts={totals}
                        lastUpdated={updated}
                        nextStep="When the check finishes you can review the rows and choose to import."
                    />
                )}

                {failed && (
                    <ErrorState
                        title="This import could not be checked"
                        message="Check that the file uses the template columns, then upload it again."
                    />
                )}

                {!checking && !failed && totals && (
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        {Object.entries(totals)
                            .filter(([, v]) => typeof v === 'number')
                            .map(([k, v]) => (
                                <StatCard key={k} label={TOTAL_LABELS[k] ?? k.replace(/_/g, ' ')} value={v} />
                            ))}
                    </div>
                )}

                {!checking && !failed && (
                    <p className="text-sm">
                        {errorCount > 0
                            ? `${errorCount} ${errorCount === 1 ? 'row has' : 'rows have'} errors and will be skipped. The other valid rows will still be imported.`
                            : 'No errors found.'}
                    </p>
                )}

                {!checking && !failed && (
                    <>
                        <div className="flex items-center gap-2">
                            <span className="text-sm font-medium">Show</span>
                            <Select value={filter} onValueChange={setFilter}>
                                <SelectTrigger className="w-44" aria-label="Which rows to show">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All rows</SelectItem>
                                    <SelectItem value="committable">Rows to import</SelectItem>
                                    <SelectItem value="errors">Rows with errors</SelectItem>
                                    <SelectItem value="duplicates">Duplicates</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <Card>
                            <CardContent className="p-0">
                                <div className="max-h-[70vh] overflow-auto">
                                    <Table>
                                        <caption className="sr-only">Rows in this import</caption>
                                        <TableHeader className="bg-card sticky top-0">
                                            <TableRow>
                                                <TableHead>Row</TableHead>
                                                <ColumnHeaders type={imp.type} />
                                                <TableHead>Status</TableHead>
                                                <TableHead>What to fix</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {filtered.map((row) => {
                                                const pill = ROW_PILL[row.status] ?? { variant: 'inactive' as const, label: row.status };
                                                return (
                                                    <TableRow key={row.id}>
                                                        <TableCell className="font-mono">{row.row_number}</TableCell>
                                                        <RowCols type={imp.type} row={row} />
                                                        <TableCell>
                                                            <StatusPill variant={pill.variant}>{pill.label}</StatusPill>
                                                        </TableCell>
                                                        <TableCell className="max-w-xs">
                                                            {(row.messages ?? []).map((m, i) => (
                                                                <div
                                                                    key={i}
                                                                    className={`flex items-start gap-1 text-xs ${m.level === 'error' ? 'text-destructive' : 'text-warning'}`}
                                                                >
                                                                    {m.level === 'error' ? (
                                                                        <XCircle className="mt-0.5 size-3 shrink-0" aria-hidden="true" />
                                                                    ) : (
                                                                        <AlertTriangle className="mt-0.5 size-3 shrink-0" aria-hidden="true" />
                                                                    )}
                                                                    <span>
                                                                        {m.level === 'error' ? 'Error: ' : 'Note: '}
                                                                        {m.text}
                                                                    </span>
                                                                </div>
                                                            ))}
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                            {filtered.length === 0 && (
                                                <TableRow>
                                                    <TableCell colSpan={9} className="text-muted-foreground text-center">
                                                        No rows match this view.
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </TableBody>
                                    </Table>
                                </div>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>

            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`${importLabel}?`}
                description={`${commitLabel(imp.type)}. ${errorCount > 0 ? `${errorCount} rows with errors will be skipped. ` : ''}This cannot be undone as a whole.`}
                confirmLabel={importLabel}
                cancelLabel="Keep reviewing"
                onConfirm={() => inertiaAction('post', route('imports.commit', imp.id))}
            />
        </AppSidebarLayout>
    );
}
