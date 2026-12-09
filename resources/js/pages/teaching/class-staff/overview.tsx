import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type ClassStaff, type SchoolClass } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface ClassWithStaff extends SchoolClass {
    display_name: string;
    class_staff: ClassStaff[];
}

interface Props {
    classes: ClassWithStaff[];
    canAssign: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Class Staff', href: '/class-staff' }];

export default function ClassStaffOverview({ classes, canAssign }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Class Staff" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-4 text-xl font-semibold">Class Staff</h1>
                <p className="text-muted-foreground mb-6 text-sm">Select a class to manage homeroom and assistant teachers.</p>

                {classes.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No classes found.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Section</TableHead>
                                    <TableHead>Staff</TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="font-medium">{c.display_name}</TableCell>
                                        <TableCell>{c.year_group?.section?.name ?? '—'}</TableCell>
                                        <TableCell>{c.class_staff?.length ?? 0}</TableCell>
                                        <TableCell>
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={`/classes/${c.id}/staff`}>{canAssign ? 'Manage' : 'View'}</Link>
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
