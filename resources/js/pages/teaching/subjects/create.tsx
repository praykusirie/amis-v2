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
    { title: 'Subjects', href: '/subjects' },
    { title: 'New Subject', href: '/subjects/create' },
];

export default function SubjectCreate({ sections }: Props) {
    const { data, setData, post, errors, processing } = useForm({
        section_id: '',
        name: '',
        code: '',
        subject_type: '',
        category: '',
        is_optional: false,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post('/subjects');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New Subject" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">New Subject</h1>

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
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} maxLength={100} />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="code">Code (optional)</Label>
                        <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} maxLength={20} placeholder="e.g. MATH" />
                        <InputError message={errors.code} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="subject_type">Type (optional)</Label>
                        <Input
                            id="subject_type"
                            value={data.subject_type}
                            onChange={(e) => setData('subject_type', e.target.value)}
                            maxLength={50}
                            placeholder="e.g. Academic"
                        />
                        <InputError message={errors.subject_type} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="category">Category (optional)</Label>
                        <Input id="category" value={data.category} onChange={(e) => setData('category', e.target.value)} maxLength={50} />
                        <InputError message={errors.category} />
                    </div>

                    <div className="flex items-center gap-2">
                        <input
                            id="is_optional"
                            type="checkbox"
                            checked={data.is_optional}
                            onChange={(e) => setData('is_optional', e.target.checked)}
                            className="h-4 w-4"
                        />
                        <Label htmlFor="is_optional">Optional subject</Label>
                    </div>

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Create
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/subjects">Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
