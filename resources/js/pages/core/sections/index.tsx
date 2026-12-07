import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    sections: Section[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sections', href: '/sections' }];

export default function SectionsIndex({ sections, canManage }: Props) {
    function handleDelete(section: Section) {
        if (confirm(`Delete section "${section.name}"? This cannot be undone.`)) {
            router.delete(`/sections/${section.id}`);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sections" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-4 text-xl font-semibold">Sections</h1>

                {sections.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No sections have been added yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Order</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canManage && <TableHead />}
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
                                            {section.is_active ? (
                                                <Badge variant="default">Active</Badge>
                                            ) : (
                                                <Badge variant="secondary">Inactive</Badge>
                                            )}
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="flex gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`/sections/${section.id}/edit`}>Edit</Link>
                                                </Button>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => handleDelete(section)}>
                                                    Delete
                                                </Button>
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
