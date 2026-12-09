import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, router } from '@inertiajs/react';
import { AlertTriangle, Download, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

interface ImportRow {
    id: number;
    row_number: number;
    status: string;
    messages: Array<{ level: string; text: string }>;
    payload: Record<string, unknown> | null;
}

interface ImportData {
    id: number;
    status: string;
    totals: Record<string, number> | null;
    original_filename: string;
    options: Record<string, unknown> | null;
}

interface Props {
    import: ImportData;
    rows: ImportRow[];
}

const STATUS_COLORS: Record<string, string> = {
    new: 'bg-green-100 text-green-800',
    update: 'bg-blue-100 text-blue-800',
    duplicate: 'bg-yellow-100 text-yellow-800',
    skipped: 'bg-gray-100 text-gray-700',
    error: 'bg-red-100 text-red-800',
    committed: 'bg-green-200 text-green-900',
};

const TERMINAL = ['ready', 'failed', 'cancelled', 'completed'];

export default function ImportPreview({ import: imp, rows: initialRows }: Props) {
    const [importStatus, setImportStatus] = useState(imp.status);
    const [totals, setTotals] = useState(imp.totals);
    const [filter, setFilter] = useState<string>('all');
    const [committing, setCommitting] = useState(false);

    // Poll until terminal status
    useEffect(() => {
        if (TERMINAL.includes(importStatus)) return;

        const id = setInterval(async () => {
            try {
                const res = await fetch(route('imports.status', imp.id));
                const data = (await res.json()) as { status: string; totals: Record<string, number> };
                setImportStatus(data.status);
                setTotals(data.totals);
                if (TERMINAL.includes(data.status)) {
                    clearInterval(id);
                    if (data.status === 'ready') {
                        // Reload to get fresh rows
                        router.reload({ only: ['import', 'rows'] });
                    }
                }
            } catch {
                // ignore transient errors
            }
        }, 2000);

        return () => clearInterval(id);
    }, [importStatus, imp.id]);

    const committable = initialRows.filter((r) => r.status === 'new' || r.status === 'update').length;

    const filtered =
        filter === 'all'
            ? initialRows
            : filter === 'committable'
              ? initialRows.filter((r) => r.status === 'new' || r.status === 'update')
              : filter === 'errors'
                ? initialRows.filter((r) => r.status === 'error')
                : initialRows.filter((r) => r.status === 'duplicate');

    function handleCommit() {
        if (!confirm('Commit these rows? This will create students and guardians.')) return;
        setCommitting(true);
        router.post(route('imports.commit', imp.id));
    }

    return (
        <AppSidebarLayout
            breadcrumbs={[
                { title: 'Import Students', href: route('imports.students.create') },
                { title: 'Preview', href: route('imports.show', imp.id) },
            ]}
        >
            <Head title="Import Preview" />
            <div className="mx-auto max-w-6xl space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">Preview: {imp.original_filename}</h1>
                        <p className="text-muted-foreground text-sm">
                            Status: <Badge className={STATUS_COLORS[importStatus] ?? ''}>{importStatus}</Badge>
                            {!TERMINAL.includes(importStatus) && ' — validating…'}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('imports.export-errors', imp.id)}>
                                <Download className="mr-1 h-4 w-4" aria-hidden="true" />
                                Error report
                            </a>
                        </Button>
                        <Button onClick={handleCommit} disabled={committable === 0 || importStatus !== 'ready' || committing}>
                            {committing ? 'Committing…' : `Confirm & commit (${committable} rows)`}
                        </Button>
                    </div>
                </div>

                {/* Totals */}
                {totals && (
                    <div className="flex flex-wrap gap-4">
                        {Object.entries(totals).map(([k, v]) => (
                            <div key={k} className="rounded-md border px-4 py-2 text-center">
                                <div className="text-2xl font-bold">{v}</div>
                                <div className="text-muted-foreground text-xs capitalize">{k}</div>
                            </div>
                        ))}
                    </div>
                )}

                {/* Filter */}
                <div className="flex items-center gap-2">
                    <span className="text-sm font-medium">Show:</span>
                    <Select value={filter} onValueChange={setFilter}>
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All rows</SelectItem>
                            <SelectItem value="committable">Committable</SelectItem>
                            <SelectItem value="errors">Errors</SelectItem>
                            <SelectItem value="duplicates">Duplicates</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Row</TableHead>
                                    <TableHead>Admission #</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Messages</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {filtered.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono">{row.row_number}</TableCell>
                                        <TableCell>{(row.payload?.admission_number as string) ?? '—'}</TableCell>
                                        <TableCell>
                                            {[row.payload?.first_name as string, row.payload?.last_name as string].filter(Boolean).join(' ') || '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge className={STATUS_COLORS[row.status] ?? ''}>{row.status}</Badge>
                                        </TableCell>
                                        <TableCell className="max-w-xs">
                                            {(row.messages ?? []).map((m, i) => (
                                                <div
                                                    key={i}
                                                    className={`flex items-start gap-1 text-xs ${m.level === 'error' ? 'text-red-600' : 'text-yellow-700'}`}
                                                >
                                                    {m.level === 'error' ? (
                                                        <XCircle className="mt-0.5 h-3 w-3 shrink-0" aria-hidden="true" />
                                                    ) : (
                                                        <AlertTriangle className="mt-0.5 h-3 w-3 shrink-0" aria-hidden="true" />
                                                    )}
                                                    {m.text}
                                                </div>
                                            ))}
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {filtered.length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={5} className="text-muted-foreground text-center">
                                            No rows to show.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
