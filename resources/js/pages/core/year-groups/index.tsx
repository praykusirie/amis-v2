import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type YearGroup } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    yearGroups: YearGroup[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Year Groups', href: '/year-groups' }];

export default function YearGroupsIndex({ yearGroups, canManage }: Props) {
    const [confirmYg, setConfirmYg] = useState<YearGroup | null>(null);

    function handleDeleteConfirm() {
        if (confirmYg) {
            router.delete(`/year-groups/${confirmYg.id}`, {
                onFinish: () => setConfirmYg(null),
            });
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Year Groups" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Year Groups</h1>
                    {canManage && (
                        <Button asChild>
                            <Link href="/year-groups/create">New Year Group</Link>
                        </Button>
                    )}
                </div>

                {yearGroups.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No year groups have been added yet.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Section</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Streams</TableHead>
                                    <TableHead>Order</TableHead>
                                    <TableHead>Status</TableHead>
                                    {canManage && <TableHead />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {yearGroups.map((yg) => (
                                    <TableRow key={yg.id}>
                                        <TableCell className="text-muted-foreground text-sm">{yg.section?.name}</TableCell>
                                        <TableCell className="font-medium">{yg.name}</TableCell>
                                        <TableCell>
                                            {yg.separate_stream ? (
                                                <Badge variant="outline">Separate</Badge>
                                            ) : (
                                                <span className="text-muted-foreground text-sm">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell>{yg.sort_order}</TableCell>
                                        <TableCell>
                                            {yg.is_active ? <Badge variant="default">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}
                                        </TableCell>
                                        {canManage && (
                                            <TableCell className="flex gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`/year-groups/${yg.id}/edit`}>Edit</Link>
                                                </Button>
                                                <Button variant="ghost" size="sm" className="text-destructive" onClick={() => setConfirmYg(yg)}>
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

            <Dialog open={confirmYg !== null} onOpenChange={(open) => !open && setConfirmYg(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Year Group</DialogTitle>
                        <DialogDescription>Delete &ldquo;{confirmYg?.name}&rdquo;? This cannot be undone.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmYg(null)}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={handleDeleteConfirm}>
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
