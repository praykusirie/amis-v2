import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type YearGroup } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    yearGroups: YearGroup[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Classes', href: '/classes' },
    { title: 'New Class', href: '/classes/create' },
];

export default function ClassCreate({ yearGroups }: Props) {
    const { data, setData, post, errors, processing } = useForm({
        year_group_id: '',
        stream: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post('/classes');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New Class" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">New Class</h1>

                <form onSubmit={submit} className="max-w-md space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="year_group_id">Year Group</Label>
                        <Select onValueChange={(v) => setData('year_group_id', v)}>
                            <SelectTrigger id="year_group_id">
                                <SelectValue placeholder="Select year group" />
                            </SelectTrigger>
                            <SelectContent>
                                {yearGroups.map((yg) => (
                                    <SelectItem key={yg.id} value={String(yg.id)}>
                                        {yg.section?.name} — {yg.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.year_group_id} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="stream">Stream (optional)</Label>
                        <Input
                            id="stream"
                            value={data.stream}
                            onChange={(e) => setData('stream', e.target.value)}
                            maxLength={10}
                            placeholder="e.g. A"
                        />
                        <p className="text-muted-foreground text-xs">Leave blank for a year group with no stream.</p>
                        <InputError message={errors.stream} />
                    </div>

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Create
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
