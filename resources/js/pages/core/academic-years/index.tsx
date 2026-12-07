import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type AcademicYear, type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Props {
    academicYears: AcademicYear[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Academic Years', href: '/academic-years' }];

export default function AcademicYearsIndex({ academicYears }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Academic Years" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Academic Years</h1>
                    <Button asChild>
                        <Link href="/academic-years/create">New Year</Link>
                    </Button>
                </div>

                {academicYears.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No academic years have been added yet.</p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Year</TableHead>
                                <TableHead>Start</TableHead>
                                <TableHead>End</TableHead>
                                <TableHead>Terms</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {academicYears.map((year) => (
                                <TableRow key={year.id}>
                                    <TableCell className="font-medium">{year.year_label}</TableCell>
                                    <TableCell>{year.start_date}</TableCell>
                                    <TableCell>{year.end_date}</TableCell>
                                    <TableCell>{year.terms_count ?? 0}</TableCell>
                                    <TableCell>
                                        {year.is_current ? <Badge variant="default">Current</Badge> : <Badge variant="secondary">Past</Badge>}
                                    </TableCell>
                                    <TableCell>
                                        <Button variant="ghost" size="sm" asChild>
                                            <Link href={`/academic-years/${year.id}`}>View</Link>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>
        </AppLayout>
    );
}
