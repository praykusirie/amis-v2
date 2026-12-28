import { CheckField } from '@/components/form/check-field';
import ReasonField from '@/components/identity/reason-field';
import { FileDropZone } from '@/components/imports/file-drop-zone';
import { ImportStepper } from '@/components/imports/import-stepper';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import { Head, useForm } from '@inertiajs/react';
import { Upload } from 'lucide-react';

export default function StaffImportUpload() {
    const { data, setData, post, processing, errors } = useForm<{
        file: File | null;
        send_now: boolean;
        update_roles: boolean;
        reason: string;
    }>({
        file: null,
        send_now: false,
        update_roles: false,
        reason: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(route('imports.staff.store'), { forceFormData: true });
    }

    return (
        <AppSidebarLayout breadcrumbs={[{ title: 'Import Staff', href: route('imports.staff.create') }]}>
            <Head title="Import Staff" />
            <div className="mx-auto max-w-2xl p-4 sm:p-6">
                <PageHeader title="Import Staff" description="Upload a file, check it, review it, then import." />
                <ImportStepper current="Upload" />
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Choose a file
                        </CardTitle>
                        <CardDescription>
                            Upload a CSV or XLSX file containing staff records. Max 5 MB.
                            <br />
                            Required columns: <code>full_name</code>, <code>email</code>. Optional: <code>role</code>, <code>sections</code>,{' '}
                            <code>phone</code>, <code>job_title</code>, <code>department</code>, <code>employment_type</code>,{' '}
                            <code>homeroom_class</code>, <code>assistant_class</code>, <code>active</code>.
                            <br />
                            Primary layout also supports: <code>SchoolEmail</code>, <code>FullName</code>, <code>IsAdmin</code>,{' '}
                            <code>IsHomeroom</code>, <code>HomeroomClass</code>, <code>AssistantClass</code>, <code>IsCPA</code>, <code>Active</code>.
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

                            <CheckField
                                id="send_now"
                                label="Send the set-password email immediately"
                                helper="Off by default. Leave it off to send the emails manually later."
                                checked={data.send_now}
                                onChange={(v) => setData('send_now', v)}
                            />

                            <CheckField
                                id="update_roles"
                                label="Apply role changes to existing staff"
                                helper="Off by default. Only profile fields are updated."
                                checked={data.update_roles}
                                onChange={(v) => setData('update_roles', v)}
                            />

                            <ReasonField
                                id="reason"
                                value={data.reason}
                                onChange={(v) => setData('reason', v)}
                                error={errors.reason}
                                hint="Required (10+ characters) when you apply role changes, or when the file sets sections for existing staff. You will be asked for your password."
                            />

                            <div className="border-warning/30 bg-warning-bg text-warning rounded-md border p-3 text-sm">
                                <strong>Note:</strong> The <code>super_admin</code> role cannot be imported. Unknown roles and{' '}
                                <code>exam_reviewer</code> without a head/deputy role will be row errors.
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
