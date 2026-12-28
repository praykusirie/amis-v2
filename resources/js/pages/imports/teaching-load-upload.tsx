import { FileDropZone } from '@/components/imports/file-drop-zone';
import { ImportStepper } from '@/components/imports/import-stepper';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';

export default function TeachingLoadImportUpload() {
    const { data, setData, post, processing, errors } = useForm<{
        file: File | null;
    }>({
        file: null,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(route('imports.teaching-load.store'), { forceFormData: true });
    }

    return (
        <AppSidebarLayout breadcrumbs={[{ title: 'Import Teaching Load', href: route('imports.teaching-load.create') }]}>
            <Head title="Import Teaching Load" />
            <div className="mx-auto max-w-2xl p-4 sm:p-6">
                <PageHeader title="Import Teaching Load" description="Upload a file, check it, review it, then import." />
                <ImportStepper current="Upload" />
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Choose a file
                        </CardTitle>
                        <CardDescription>
                            Upload a CSV or XLSX file containing teacher assignments. Max 5 MB.
                            <br />
                            <strong>Primary layout:</strong> columns <code>TeacherEmail</code>, <code>SubjectName</code>, <code>ClassName</code>.
                            <br />
                            <strong>v1 layout:</strong> columns <code>Teachers Name</code>, <code>Subjects</code> (with optional <code>S/N</code> for
                            block grouping). The Subjects column holds combined subject + class entries like <code>Science year 9A</code> or{' '}
                            <code>Chemistry Year 10 A&amp;B</code>.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <FileDropZone
                                file={data.file}
                                onChange={(file) => setData('file', file)}
                                error={errors.file}
                                hint="CSV or XLSX, up to 5 MB"
                            />

                            <div className="border-warning/30 bg-warning-bg text-warning rounded-md border p-3 text-sm">
                                <strong>Note:</strong> Teachers are matched by email (primary layout) or by name (v1 layout). An ambiguous name match
                                is a row error. Duplicate assignments are skipped automatically.
                            </div>

                            <Button
                                type="submit"
                                disabled={processing || !data.file}
                                aria-describedby={!data.file ? 'file-why' : undefined}
                                className="max-md:h-11"
                            >
                                {processing ? <InlineSpinner label="Uploading…" /> : 'Upload and validate'}
                            </Button>
                            {!data.file && (
                                <p id="file-why" className="text-muted-foreground text-sm">
                                    Choose a file to continue.
                                </p>
                            )}
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
