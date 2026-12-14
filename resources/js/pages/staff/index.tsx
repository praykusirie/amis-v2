import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated, type StaffMember } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    staff: Paginated<StaffMember>;
    roles: string[];
    filters: { search?: string; role?: string; active?: string };
    canManage: boolean;
    limited: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Staff', href: '/staff' }];

export default function StaffIndex({ staff, roles, filters, canManage, limited }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    function applyFilter(params: Record<string, string | undefined>) {
        router.get('/staff', { ...filters, ...params, page: undefined }, { preserveState: true, replace: true });
    }

    function handleSearch(e: React.FormEvent) {
        e.preventDefault();
        applyFilter({ search });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Staff" />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-xl font-semibold">Staff</h1>
                    {canManage && (
                        <Button asChild>
                            <Link href="/staff/create">Add Staff Member</Link>
                        </Button>
                    )}
                </div>

                {/* Filters */}
                <div className="mb-4 flex flex-col gap-2 sm:flex-row">
                    <form onSubmit={handleSearch} className="flex gap-2">
                        <Input
                            placeholder={limited ? 'Search name…' : 'Search name or email…'}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-56"
                        />
                        <Button type="submit" variant="outline" size="sm">
                            Search
                        </Button>
                    </form>

                    <Select value={filters.role ?? ''} onValueChange={(v) => applyFilter({ role: v || undefined })}>
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="All roles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="">All roles</SelectItem>
                            {roles.map((r) => (
                                <SelectItem key={r} value={r}>
                                    {r.replace(/_/g, ' ')}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {!limited && (
                        <Select value={filters.active ?? ''} onValueChange={(v) => applyFilter({ active: v || undefined })}>
                            <SelectTrigger className="w-36">
                                <SelectValue placeholder="All status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="">All status</SelectItem>
                                <SelectItem value="1">Active</SelectItem>
                                <SelectItem value="0">Inactive</SelectItem>
                            </SelectContent>
                        </Select>
                    )}
                </div>

                {staff.data.length === 0 ? (
                    <p className="text-muted-foreground text-sm">No staff members found.</p>
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Name</TableHead>
                                        {!limited && <TableHead>Email</TableHead>}
                                        <TableHead>Role</TableHead>
                                        <TableHead>Job Title</TableHead>
                                        {!limited && <TableHead>Status</TableHead>}
                                        <TableHead />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {staff.data.map((member) => (
                                        <TableRow key={member.id}>
                                            <TableCell className="font-medium">{member.name}</TableCell>
                                            {!limited && <TableCell className="text-muted-foreground text-sm">{member.email}</TableCell>}
                                            <TableCell>
                                                {member.roles[0] ? (
                                                    <Badge variant="outline">{member.roles[0].name.replace(/_/g, ' ')}</Badge>
                                                ) : (
                                                    <span className="text-muted-foreground text-sm">—</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground text-sm">{member.staff_profile?.job_title ?? '—'}</TableCell>
                                            {!limited && (
                                                <TableCell>
                                                    {member.is_active ? (
                                                        <Badge variant="default">Active</Badge>
                                                    ) : (
                                                        <Badge variant="secondary">Inactive</Badge>
                                                    )}
                                                </TableCell>
                                            )}
                                            <TableCell>
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`/staff/${member.id}`}>View</Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        {/* Pagination */}
                        {staff.last_page > 1 && (
                            <div className="mt-4 flex items-center justify-between text-sm">
                                <span className="text-muted-foreground">
                                    {staff.from}–{staff.to} of {staff.total}
                                </span>
                                <div className="flex gap-1">
                                    {staff.prev_page_url && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={staff.prev_page_url}>Previous</Link>
                                        </Button>
                                    )}
                                    {staff.next_page_url && (
                                        <Button variant="outline" size="sm" asChild>
                                            <Link href={staff.next_page_url}>Next</Link>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
