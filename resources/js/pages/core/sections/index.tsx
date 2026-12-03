import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head } from '@inertiajs/react';

interface Props {
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sections', href: '/sections' }];

export default function SectionsIndex({ sections }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sections" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-4 text-xl font-semibold">Sections</h1>

                {sections.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No sections have been added yet.</p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Code</TableHead>
                                <TableHead>Order</TableHead>
                                <TableHead>Status</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {sections.map((section) => (
                                <TableRow key={section.id}>
                                    <TableCell className="font-medium">{section.name}</TableCell>
                                    <TableCell>
                                        <code className="text-xs">{section.code}</code>
                                    </TableCell>
                                    <TableCell>{section.sort_order}</TableCell>
                                    <TableCell>
                                        {section.is_active ? <Badge variant="default">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}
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
