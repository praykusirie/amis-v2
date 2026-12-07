import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SchoolClass } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    schoolClass: SchoolClass & { year_group: { id: number; name: string; section: { name: string } } };
}

export default function ClassEdit({ schoolClass }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Classes', href: '/classes' },
        { title: `Edit ${schoolClass.display_name}`, href: `/classes/${schoolClass.id}/edit` },
    ];

    const { data, setData, patch, errors, processing } = useForm({
        stream: schoolClass.stream ?? '',
        is_active: schoolClass.is_active,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/classes/${schoolClass.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Edit Class</h1>

                <form onSubmit={submit} className="max-w-md space-y-4">
                    <div className="space-y-1">
                        <Label>Year Group</Label>
                        <Input
                            value={`${schoolClass.year_group.section.name} — ${schoolClass.year_group.name}`}
                            disabled
                            aria-label="Year group (immutable)"
                        />
                        <p className="text-muted-foreground text-xs">Year group cannot be changed.</p>
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="stream">Stream</Label>
                        <Input
                            id="stream"
                            value={data.stream}
                            onChange={(e) => setData('stream', e.target.value)}
                            maxLength={10}
                            placeholder="e.g. A (leave blank for no stream)"
                        />
                        <InputError message={errors.stream} />
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            id="is_active"
                            type="checkbox"
                            checked={data.is_active}
                            onChange={(e) => setData('is_active', e.target.checked)}
                            className="h-4 w-4"
                        />
                        <Label htmlFor="is_active">Active</Label>
                    </div>

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Save
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/classes">Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
