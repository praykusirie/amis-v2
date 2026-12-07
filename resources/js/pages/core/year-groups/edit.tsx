import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type YearGroup } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    yearGroup: YearGroup & { section: { id: number; name: string } };
}

export default function YearGroupEdit({ yearGroup }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Year Groups', href: '/year-groups' },
        { title: `Edit ${yearGroup.name}`, href: `/year-groups/${yearGroup.id}/edit` },
    ];

    const { data, setData, patch, errors, processing } = useForm({
        name: yearGroup.name,
        separate_stream: yearGroup.separate_stream,
        sort_order: yearGroup.sort_order,
        is_active: yearGroup.is_active,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/year-groups/${yearGroup.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${yearGroup.name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Edit Year Group</h1>

                <form onSubmit={submit} className="max-w-md space-y-4">
                    <div className="space-y-1">
                        <Label>Section</Label>
                        <Input value={yearGroup.section.name} disabled aria-label="Section (immutable)" />
                        <p className="text-muted-foreground text-xs">Section cannot be changed.</p>
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="name">Name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={50} />
                        <InputError message={errors.name} />
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            id="separate_stream"
                            type="checkbox"
                            checked={data.separate_stream}
                            onChange={(e) => setData('separate_stream', e.target.checked)}
                            className="h-4 w-4"
                        />
                        <Label htmlFor="separate_stream">Separate stream label (e.g. "Senior A")</Label>
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="sort_order">Sort Order</Label>
                        <Input
                            id="sort_order"
                            type="number"
                            min={0}
                            max={255}
                            value={data.sort_order}
                            onChange={(e) => setData('sort_order', Number(e.target.value))}
                        />
                        <InputError message={errors.sort_order} />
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
                            <Link href="/year-groups">Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
