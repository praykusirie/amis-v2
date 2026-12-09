import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, Link } from '@inertiajs/react';
import { CheckCircle } from 'lucide-react';

interface ImportData {
    id: number;
    status: string;
    totals: Record<string, number> | null;
    original_filename: string;
}

interface Props {
    import: ImportData;
}

const LABEL: Record<string, string> = {
    created: 'Students created',
    linked: 'Guardians linked',
    updated: 'Guardian-only updates',
    skipped: 'Skipped (duplicates)',
    failed: 'Failed rows',
};

export default function ImportResult({ import: imp }: Props) {
    return (
        <AppSidebarLayout
            breadcrumbs={[
                { title: 'Import Students', href: route('imports.students.create') },
                { title: 'Result', href: route('imports.result', imp.id) },
            ]}
        >
            <Head title="Import Result" />
            <div className="mx-auto max-w-xl space-y-6 p-6">
                <div className="flex items-center gap-3">
                    <CheckCircle className="h-6 w-6 text-green-600" aria-hidden="true" />
                    <h1 className="text-xl font-semibold">Import complete: {imp.original_filename}</h1>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Summary</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {imp.totals ? (
                            <dl className="space-y-2">
                                {Object.entries(imp.totals).map(([k, v]) => (
                                    <div key={k} className="flex justify-between border-b py-1 last:border-0">
                                        <dt className="text-sm">{LABEL[k] ?? k}</dt>
                                        <dd className="font-mono font-semibold">{v}</dd>
                                    </div>
                                ))}
                            </dl>
                        ) : (
                            <p className="text-muted-foreground text-sm">Results not yet available. Refresh this page.</p>
                        )}
                    </CardContent>
                </Card>

                <Button asChild variant="outline">
                    <Link href={route('imports.students.create')}>Import another file</Link>
                </Button>
            </div>
        </AppSidebarLayout>
    );
}
