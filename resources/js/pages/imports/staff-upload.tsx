import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
            <div className="mx-auto max-w-2xl p-6">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Import Staff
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

                            <div className="flex items-center gap-3">
                                <Checkbox id="send_now" checked={data.send_now} onCheckedChange={(v) => setData('send_now', Boolean(v))} />
                                <Label htmlFor="send_now">Send set-password email immediately (default: off — send manually later)</Label>
                            </div>

                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="update_roles"
                                    checked={data.update_roles}
                                    onCheckedChange={(v) => setData('update_roles', Boolean(v))}
                                />
                                <Label htmlFor="update_roles">
                                    Apply role changes to existing staff (default: off — only profile fields updated)
                                </Label>
                            </div>

                            <ReasonField
                                id="reason"
                                value={data.reason}
                                onChange={(v) => setData('reason', v)}
                                error={errors.reason}
                                hint="Required (10+ characters) when you apply role changes, or when the file sets sections for existing staff. You will be asked for your password."
                            />

                            <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                <strong>Note:</strong> The <code>super_admin</code> role cannot be imported. Unknown roles and{' '}
                                <code>exam_reviewer</code> without a head/deputy role will be row errors.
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
