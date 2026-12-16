import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    sections: Section[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sections', href: '/sections' }];

export default function SectionsIndex({ sections, canManage }: Props) {
    const [pending, setPending] = useState<Section | null>(null);

    function handleDelete(section: Section) {
        setPending(section);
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

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Delete section ${pending?.name ?? ''}?`}
                description="This cannot be undone."
                confirmLabel="Delete section"
                cancelLabel="Keep section"
                destructive
                onConfirm={() => inertiaAction('delete', `/sections/${pending!.id}`)}
            />
        </AppLayout>
    );
}
