import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SchoolClass } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface ClassWithDisplay extends SchoolClass {
    display_name: string;
}

interface Props {
    classes: ClassWithDisplay[];
    canAssign: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Optional Subjects', href: '/student-subjects' }];

export default function StudentSubjectsOverview({ classes, canAssign }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Optional Subjects" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-4 text-xl font-semibold">Optional Subject Enrolments</h1>
                <p className="text-muted-foreground mb-6 text-sm">Select a class to manage students' optional subject enrolments.</p>

                {classes.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No classes found.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Section</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="font-medium">{c.display_name}</TableCell>
                                        <TableCell>{c.year_group?.section?.name ?? '—'}</TableCell>
                                        <TableCell>
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={`/classes/${c.id}/student-subjects`}>{canAssign ? 'Manage' : 'View'}</Link>
                                            </Button>
                                        </TableCell>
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
