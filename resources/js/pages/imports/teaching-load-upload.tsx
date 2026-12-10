import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
            <div className="mx-auto max-w-2xl p-6">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Import Teaching Load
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
                            <div className="space-y-2">
                                <Label htmlFor="file">File (.csv or .xlsx)</Label>
                                <Input
                                    id="file"
                                    type="file"
                                    accept=".csv,.xlsx"
                                    onChange={(e) => setData('file', e.target.files?.[0] ?? null)}
                                    required
                                />
                                <InputError message={errors.file} />
                            </div>

                            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                <strong>Note:</strong> Teachers are matched by email (primary layout) or by name (v1 layout). An ambiguous name match
                                is a row error. Duplicate assignments are skipped automatically.
                            </div>

                            <Button type="submit" disabled={processing || !data.file}>
                                {processing ? 'Uploading…' : 'Upload and validate'}
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppSidebarLayout>
    );
}
