import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    section: Section;
}

export default function SectionEdit({ section }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sections', href: '/sections' },
        { title: `Edit ${section.name}`, href: `/sections/${section.id}/edit` },
    ];

    const { data, setData, patch, errors, processing } = useForm({
        name: section.name,
        sort_order: section.sort_order,
        is_active: section.is_active,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(route('sections.update', section.id));
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${section.name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Edit Section</h1>

                <form onSubmit={submit} className="max-w-md space-y-4">
                    <div className="space-y-1">
                        <Label>Code</Label>
                        <Input value={section.code} disabled aria-label="Code (immutable)" />
                        <p className="text-muted-foreground text-xs">Code cannot be changed.</p>
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="name">Name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={100} />
                        <InputError message={errors.name} />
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
                        <InputError message={errors.is_active} />
                    </div>

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Save
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('sections.index')}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
