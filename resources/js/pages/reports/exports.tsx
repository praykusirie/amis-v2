import { type Column, DataTable } from '@/components/data-table/data-table';
import { ListCard } from '@/components/list-card';
import { LongJobNotice } from '@/components/long-job-notice';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/dates';
import { exportsBusyLine } from '@/lib/long-job';
import { type ReportExportItem } from '@/types/reports';
import { Head, router } from '@inertiajs/react';
import { useEffect } from 'react';

const FORMAT = { csv: 'CSV', xlsx: 'Excel', pdf: 'PDF' } as const;

function Status({ e }: { e: ReportExportItem }) {
    switch (e.status) {
        case 'ready':
            return <StatusPill variant="success">Ready</StatusPill>;
        case 'failed':
            return <StatusPill variant="error">Failed</StatusPill>;
        case 'expired':
            return <StatusPill variant="inactive">Expired</StatusPill>;
        default:
            return <StatusPill variant="pending">{e.status === 'running' ? 'Preparing' : 'Waiting'}</StatusPill>;
    }
}

export default function ReportExports({ exports }: { exports: ReportExportItem[] }) {
    const preparing = exports.filter((e) => e.status === 'queued' || e.status === 'running').length;
    const busy = preparing > 0;

    // Check again every few seconds while a file is still being made.
    useEffect(() => {
        if (!busy) return;
        const id = window.setInterval(() => router.reload({ only: ['exports'] }), 4000);
        return () => window.clearInterval(id);
    }, [busy]);

    const action = (e: ReportExportItem) =>
        e.download_url ? (
            <Button asChild size="sm" className="max-md:h-11">
                <a href={e.download_url}>Download</a>
            </Button>
        ) : e.message ? (
            <span className="text-muted-foreground text-sm">{e.message}</span>
        ) : null;

    const columns: Column<ReportExportItem>[] = [
        { id: 'report', header: 'Report', cell: (e) => e.title },
        { id: 'format', header: 'Format', cell: (e) => FORMAT[e.format] },
        { id: 'status', header: 'Status', cell: (e) => <Status e={e} /> },
        { id: 'rows', header: 'Rows', align: 'right', cell: (e) => e.rows.toLocaleString('en-GB') },
        { id: 'created', header: 'Requested', cell: (e) => formatDateTime(e.created_at) },
        { id: 'expires', header: 'Kept until', cell: (e) => formatDateTime(e.expires_at) },
        { id: 'file', header: 'File', cell: action },
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: '#' },
                { title: 'My exports', href: '/reports/exports' },
            ]}
        >
            <Head title="My exports" />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="My exports"
                    description="Large exports and PDFs are prepared here. Files are kept for 7 days, and only you can download them."
                />
                {busy && (
                    <div className="bg-card mb-4 rounded-xl border p-4">
                        <LongJobNotice title="Your files are being prepared">
                            <p className="text-muted-foreground text-sm">{exportsBusyLine(preparing)}</p>
                        </LongJobNotice>
                    </div>
                )}
                <ListCard>
                    <DataTable
                        flush
                        caption="My exports"
                        columns={columns}
                        rows={exports}
                        getRowKey={(e) => e.id}
                        noun="exports"
                        mobileCard={(e) => (
                            <div className="space-y-2">
                                <p className="font-medium">
                                    {e.title} <span className="text-muted-foreground text-sm">({FORMAT[e.format]})</span>
                                </p>
                                <Status e={e} />
                                <p className="text-muted-foreground text-sm">Requested {formatDateTime(e.created_at)}</p>
                                {action(e)}
                            </div>
                        )}
                        empty={{ title: 'No exports yet', description: 'Open a report and choose CSV, Excel or PDF. Large files appear here.' }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
