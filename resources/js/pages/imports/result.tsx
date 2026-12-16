import { ErrorState } from '@/components/error-state';
import { ImportStatusPanel } from '@/components/imports/import-status-panel';
import { ImportStepper } from '@/components/imports/import-stepper';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Button } from '@/components/ui/button';
import { useImportStatus } from '@/hooks/use-import-status';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle } from 'lucide-react';

interface ImportData {
    id: number;
    type: string;
    status: string;
    totals: Record<string, number> | null;
    original_filename: string;
}

interface Props {
    import: ImportData;
}

const LABEL: Record<string, string> = {
    created: 'Created',
    linked: 'Guardians linked',
    updated: 'Updated',
    skipped: 'Skipped (duplicates)',
    failed: 'Failed rows',
};

/** Where to go next, by import type. */
const NEXT: Record<string, { href: string; label: string }> = {
    students: { href: '/students', label: 'View students' },
    staff: { href: '/staff', label: 'View staff' },
    teaching_load: { href: '/classes', label: 'View classes' },
};

export default function ImportResult({ import: imp }: Props) {
    const { status, totals, updated, done } = useImportStatus(route('imports.status', imp.id), { status: imp.status, totals: imp.totals }, () =>
        router.reload({ only: ['import'] }),
    );
    const next = NEXT[imp.type] ?? NEXT.students;
    const finished = status === 'completed';
    const failed = status === 'failed' || status === 'cancelled';

    return (
        <AppSidebarLayout
            breadcrumbs={[
                { title: 'Import Students', href: route('imports.students.create') },
                { title: 'Result', href: route('imports.result', imp.id) },
            ]}
        >
            <Head title="Import result" />
            <div className="mx-auto max-w-3xl space-y-6 p-4 sm:p-6">
                <ImportStepper current={finished || failed ? 'Result' : 'Import'} />
                <PageHeader
                    title={finished ? 'Import complete' : failed ? 'Import did not finish' : 'Importing…'}
                    description={imp.original_filename}
                />

                {!done && (
                    <ImportStatusPanel
                        title="Importing your rows"
                        counts={totals}
                        lastUpdated={updated}
                        nextStep="When it finishes, the counts appear here."
                    />
                )}

                {failed && (
                    <ErrorState
                        title="The import did not finish"
                        message="Nothing more was imported. Upload the file again, or ask an administrator for help."
                    />
                )}

                {finished && (
                    <>
                        <p className="flex items-center gap-2 text-sm">
                            <CheckCircle className="text-success size-5" aria-hidden />
                            Your file was imported. Rows with problems were skipped and are in the error report.
                        </p>
                        {totals ? (
                            <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
                                {Object.entries(totals)
                                    .filter(([, v]) => typeof v === 'number')
                                    .map(([k, v]) => (
                                        <StatCard key={k} label={LABEL[k] ?? k.replace(/_/g, ' ')} value={v} />
                                    ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">Counts are not available for this import.</p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button asChild className="max-md:h-11">
                                <Link href={next.href}>{next.label}</Link>
                            </Button>
                            <Button variant="outline" asChild className="max-md:h-11">
                                <a href={route('imports.export-errors', imp.id)}>Download error report</a>
                            </Button>
                            <Button variant="outline" asChild className="max-md:h-11">
                                <Link href={route('imports.students.create')}>Import another file</Link>
                            </Button>
                        </div>
                    </>
                )}
            </div>
        </AppSidebarLayout>
    );
}
