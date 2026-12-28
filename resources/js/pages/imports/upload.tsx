import { CheckField } from '@/components/form/check-field';
import { SelectField } from '@/components/form/select-field';
import { FileDropZone } from '@/components/imports/file-drop-zone';
import { ImportStepper } from '@/components/imports/import-stepper';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';

interface SchoolClassOption {
    id: number;
    name: string;
}

interface Props {
    classes: SchoolClassOption[];
}

export default function ImportUpload({ classes }: Props) {
    const { data, setData, post, processing, errors } = useForm<{
        file: File | null;
        default_class_id: string;
        update_contacts_only: boolean;
    }>({
        file: null,
        default_class_id: '',
        update_contacts_only: false,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(route('imports.students.store'), { forceFormData: true });
    }

    return (
        <AppSidebarLayout breadcrumbs={[{ title: 'Import Students', href: route('imports.students.create') }]}>
            <Head title="Import Students" />
            <div className="mx-auto max-w-2xl p-4 sm:p-6">
                <PageHeader title="Import Students" description="Upload a file, check it, review it, then import." />
                <ImportStepper current="Upload" />
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Choose a file
                        </CardTitle>
                        <CardDescription>
                            Upload a CSV or XLSX file. Max 5 MB, 2,000 rows.{' '}
                            <a href={route('imports.template.students')} className="underline">
                                Download template
                            </a>
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-6">
                            <FileDropZone
                                file={data.file}
                                onChange={(file) => setData('file', file)}
                                error={errors.file}
                                hint="CSV or XLSX, up to 5 MB and 2,000 rows"
                                templateHref={route('imports.template.students')}
                            />

                            <SelectField
                                id="default_class_id"
                                label="Default class"
                                helper="Used for rows in a file without a class column."
                                placeholder="None — the file must contain a class column"
                                clearLabel="None — the file must contain a class column"
                                value={data.default_class_id}
                                onChange={(v) => setData('default_class_id', v)}
                                options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                                error={errors.default_class_id}
                            />

                            <CheckField
                                id="update_contacts_only"
                                label="Update guardian contacts only"
                                helper="Does not add new students, and leaves existing students' fields unchanged."
                                checked={data.update_contacts_only}
                                onChange={(v) => setData('update_contacts_only', v)}
                            />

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
