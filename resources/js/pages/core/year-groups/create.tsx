import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Year Groups', href: '/year-groups' },
    { title: 'New Year Group', href: '/year-groups/create' },
];

export default function YearGroupCreate({ sections }: Props) {
    const { data, setData, post, errors, processing } = useForm({
        section_id: '',
        name: '',
        separate_stream: false,
        sort_order: 0,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post('/year-groups');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New Year Group" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">New Year Group</h1>

                <form onSubmit={submit} className="max-w-md space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="section_id">Section</Label>
                        <Select onValueChange={(v) => setData('section_id', v)}>
                            <SelectTrigger id="section_id">
                                <SelectValue placeholder="Select section" />
                            </SelectTrigger>
                            <SelectContent>
                                {sections.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.section_id} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            required
                            maxLength={50}
                            placeholder="e.g. Year 7"
                        />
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

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Create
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
