import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section, type Subject } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    subjects: Subject[];
    sections: Section[];
    filters: { section_id: string | null };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Subjects', href: '/subjects' }];

export default function SubjectsIndex({ subjects, sections, filters, canManage }: Props) {
    function handleDeactivate(subject: Subject) {
        if (confirm(`Deactivate "${subject.name}"? It will no longer appear in assignments.`)) {
            router.post(`/subjects/${subject.id}/deactivate`);
        }
    }

    function handleSectionFilter(value: string) {
        router.get('/subjects', value === 'all' ? {} : { section_id: value }, { preserveState: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Subjects" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Subjects</h1>
                    {canManage && (
                        <Button asChild>
                            <Link href="/subjects/create">New Subject</Link>
                        </Button>
                    )}
                </div>

                <div className="mb-4 max-w-xs">
                    <Select onValueChange={handleSectionFilter} defaultValue={filters.section_id ?? 'all'}>
                        <SelectTrigger>
                            <SelectValue placeholder="All sections" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All sections</SelectItem>
                            {sections.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {subjects.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No subjects found.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Section</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Optional</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canManage && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {subjects.map((subject) => (
                                    <TableRow key={subject.id}>
                                        <TableCell className="font-medium">{subject.name}</TableCell>
                                        <TableCell>{subject.code ? <code className="text-xs">{subject.code}</code> : '—'}</TableCell>
                                        <TableCell>{subject.section?.name ?? '—'}</TableCell>
                                        <TableCell>{subject.subject_type ?? '—'}</TableCell>
                                        <TableCell>{subject.is_optional ? <Badge variant="outline">Optional</Badge> : '—'}</TableCell>
                                        <TableCell>
                                            {subject.is_active ? (
                                                <Badge variant="default">Active</Badge>
                                            ) : (
                                                <Badge variant="secondary">Inactive</Badge>
                                            )}
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="flex gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`/subjects/${subject.id}/edit`}>Edit</Link>
                                                </Button>
                                                {subject.is_active && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="text-destructive"
                                                        onClick={() => handleDeactivate(subject)}
                                                    >
                                                        Deactivate
                                                    </Button>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
