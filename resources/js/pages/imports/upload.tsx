import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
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
            <div className="mx-auto max-w-2xl p-6">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Upload className="h-5 w-5" aria-hidden="true" />
                            Import Students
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

                            <div className="space-y-2">
                                <Label htmlFor="default_class_id">Default class (for files without a class column)</Label>
                                <Select value={data.default_class_id} onValueChange={(v) => setData('default_class_id', v)}>
                                    <SelectTrigger id="default_class_id">
                                        <SelectValue placeholder="None — file must contain class column" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {classes.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.default_class_id} />
                            </div>

                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="update_contacts_only"
                                    checked={data.update_contacts_only}
                                    onCheckedChange={(v) => setData('update_contacts_only', Boolean(v))}
                                />
                                <Label htmlFor="update_contacts_only">
                                    Update guardian contacts only (do not add new students; existing students' fields unchanged)
                                </Label>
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
