import { InlineSpinner } from '@/components/inline-spinner';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Subject } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    subject: Subject;
}

export default function SubjectEdit({ subject }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Subjects', href: '/subjects' },
        { title: `Edit ${subject.name}`, href: `/subjects/${subject.id}/edit` },
    ];

    const { data, setData, patch, errors, processing } = useForm({
        name: subject.name,
        code: subject.code ?? '',
        subject_type: subject.subject_type ?? '',
        category: subject.category ?? '',
        is_optional: subject.is_optional,
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/subjects/${subject.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${subject.name}`} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Edit subject" description="Change how this subject is described." />

                <Card className="max-w-xl">
                    <CardContent className="p-5">
                        <form onSubmit={submit} className="space-y-4">
                            <div className="space-y-1">
                                <Label>Section</Label>
                                <Input value={subject.section?.name ?? '—'} disabled aria-label="Section (immutable)" />
                                <p className="text-muted-foreground text-xs">Section cannot be changed.</p>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="name">
                                    Name{' '}
                                    <span aria-hidden className="text-destructive">
                                        *
                                    </span>
                                    <span className="sr-only">(required)</span>
                                </Label>
                                <Input
                                    id="name"
                                    required
                                    aria-invalid={!!errors.name}
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    maxLength={100}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="code">Code (optional)</Label>
                                <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} maxLength={20} />
                                <InputError message={errors.code} />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="subject_type">Type (optional)</Label>
                                <Input
                                    id="subject_type"
                                    value={data.subject_type}
                                    onChange={(e) => setData('subject_type', e.target.value)}
                                    maxLength={50}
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
                                <Button type="submit" disabled={processing} className="max-md:h-11">
                                    {processing ? <InlineSpinner label="Saving…" /> : 'Save changes'}
                                </Button>
                                <Button variant="outline" asChild className="max-md:h-11">
                                    <Link href="/subjects">Cancel</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
