import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated, type SchoolClass, type Section, type Student } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    students: Paginated<Student>;
    sections: Section[];
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
    filters: { search?: string; class_id?: string; section_id?: string; status?: string };
    canAdd: boolean;
    canEdit: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Students', href: '/students' }];

export default function StudentsIndex({ students, sections, classes, filters, canAdd, canEdit }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function applyFilter(params: Record<string, string | undefined>) {
        router.get('/students', { ...filters, ...params, page: undefined }, { preserveState: true, replace: true });
    }

    function handleSearch(e: React.FormEvent) {
        e.preventDefault();
        applyFilter({ search });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Students" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-xl font-semibold">Students</h1>
                    {canAdd && (
                        <Button asChild>
                            <Link href="/students/create">Add Student</Link>
                        </Button>
                    )}
                </div>

                <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <form onSubmit={handleSearch} className="flex gap-2">
                        <Input placeholder="Name or admission no…" value={search} onChange={(e) => setSearch(e.target.value)} className="w-56" />
                        <Button type="submit" variant="outline" size="sm">
                            Search
                        </Button>
                    </form>

                    <Select value={filters.section_id ?? ''} onValueChange={(v) => applyFilter({ section_id: v || undefined, class_id: undefined })}>
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="All sections" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="">All sections</SelectItem>
                            {sections.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={filters.class_id ?? ''} onValueChange={(v) => applyFilter({ class_id: v || undefined })}>
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="All classes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="">All classes</SelectItem>
                            {classes.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.display_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={filters.status ?? ''} onValueChange={(v) => applyFilter({ status: v || undefined })}>
                        <SelectTrigger className="w-32">
                            <SelectValue placeholder="All status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="">All status</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="left">Left</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {students.data.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No students found.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Admission No</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Gender</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canEdit && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {students.data.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell className="font-mono text-sm">{s.admission_number}</TableCell>
                                        <TableCell>
                                            <Link href={`/students/${s.id}`} className="font-medium hover:underline">
                                                {s.last_name}, {s.first_name}
                                                {s.preferred_name && <span className="text-muted-foreground"> ({s.preferred_name})</span>}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-sm">
                                            {s.active_enrollment?.school_class?.display_name ?? <span className="text-muted-foreground">—</span>}
                                        </TableCell>
                                        <TableCell>{s.gender}</TableCell>
                                        <TableCell>
                                            {s.status === 'active' ? (
                                                <Badge variant="default">Active</Badge>
                                            ) : (
                                                <Badge variant="secondary">Left</Badge>
                                            )}
                                        </TableCell>
                                        {canEdit && (
                                            <TableCell>
                                                <Button asChild variant="ghost" size="sm">
                                                    <Link href={`/students/${s.id}/edit`}>Edit</Link>
                                                </Button>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {/* Pagination */}
                {students.last_page > 1 && (
                    <div className="mt-4 flex justify-center gap-1">
                        {students.prev_page_url && (
                            <Button variant="outline" size="sm" onClick={() => router.get(students.prev_page_url!)}>
                                Previous
                            </Button>
                        )}
                        <span className="flex items-center px-3 text-sm">
                            {students.current_page} / {students.last_page}
                        </span>
                        {students.next_page_url && (
                            <Button variant="outline" size="sm" onClick={() => router.get(students.next_page_url!)}>
                                Next
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
