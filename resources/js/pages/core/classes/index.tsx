import { ConfirmDialog } from '@/components/confirm-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type SchoolClass } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    classes: SchoolClass[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Classes', href: '/classes' }];

export default function ClassesIndex({ classes, canManage }: Props) {
    const [pending, setPending] = useState<SchoolClass | null>(null);

    function handleDelete(c: SchoolClass) {
        setPending(c);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Classes" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Classes</h1>
                    {canManage && (
                        <Button asChild>
                            <Link href="/classes/create">New Class</Link>
                        </Button>
                    )}
                </div>

                {classes.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No classes have been added yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Class</TableHead>
                                    <TableHead>Year Group</TableHead>
                                    <TableHead>Section</TableHead>
                                    <TableHead>Stream</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canManage && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {classes.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="font-medium">{c.display_name}</TableCell>
                                        <TableCell>{c.year_group?.name}</TableCell>
                                        <TableCell className="text-muted-foreground text-sm">{c.year_group?.section?.name}</TableCell>
                                        <TableCell>{c.stream ?? <span className="text-muted-foreground">—</span>}</TableCell>
                                        <TableCell>
                                            {c.is_active ? <Badge variant="default">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="flex gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`/classes/${c.id}/edit`}>Edit</Link>
                                                </Button>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => handleDelete(c)}>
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
                title={`Delete class ${pending?.display_name ?? ''}?`}
                description="This cannot be undone."
                confirmLabel="Delete class"
                cancelLabel="Keep class"
                destructive
                onConfirm={() => inertiaAction('delete', `/classes/${pending!.id}`)}
            />
        </AppLayout>
    );
}
