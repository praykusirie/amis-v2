import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { StatusPill } from '@/components/status-pill';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { roleLabel } from '@/lib/roles';
import { type BreadcrumbItem, type Paginated, type StaffMember } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Props {
    staff: Paginated<StaffMember>;
    roles: string[];
    filters: { search?: string; role?: string; active?: string; sort?: string; dir?: 'asc' | 'desc' };
    canManage: boolean;
    limited: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Staff', href: '/staff' }];

export default function StaffIndex({ staff, roles, filters, canManage, limited }: Props) {
    const { busy, visit } = useTableQuery('/staff', filters);
    const hasFilters = !!(filters.search || filters.role || filters.active);

    // A limited viewer never receives email or status, so those columns do not exist for them.
    const columns: Column<StaffMember>[] = [
        {
            id: 'name',
            header: 'Name',
            sortKey: 'name',
            cell: (m) => <PersonCell name={m.name} secondary={limited ? null : m.email} />,
        },
        {
            id: 'role',
            header: 'Role',
            cell: (m) => (m.roles[0] ? roleLabel(m.roles[0].name) : <span className="text-muted-foreground">No role</span>),
        },
        { id: 'job', header: 'Job title', cell: (m) => m.staff_profile?.job_title ?? <span className="text-muted-foreground">—</span> },
        ...(limited
            ? []
            : [
                  {
                      id: 'status',
                      header: 'Status',
                      sortKey: 'is_active',
                      cell: (m: StaffMember) =>
                          m.is_active ? <StatusPill variant="active">Active</StatusPill> : <StatusPill variant="inactive">Inactive</StatusPill>,
                  },
              ]),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Staff" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Staff"
                    description="Everyone who works at the school, with their role and access."
                    action={
                        canManage && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/staff/create">Add staff member</Link>
                            </Button>
                        )
                    }
                />

                <Toolbar
                    searchLabel={limited ? 'Search by name' : 'Search by name or email'}
                    searchValue={filters.search ?? ''}
                    onSearch={(search) => visit({ search })}
                    hasActiveFilters={hasFilters}
                    onClear={() => visit({ search: undefined, role: undefined, active: undefined })}
                    resultCount={staff.total}
                    resultNoun={staff.total === 1 ? 'staff member' : 'staff members'}
                >
                    <Select value={filters.role ?? 'all'} onValueChange={(v) => visit({ role: v === 'all' ? undefined : v })}>
                        <SelectTrigger className="w-full sm:w-48" aria-label="Filter by role">
                            <SelectValue placeholder="All roles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All roles</SelectItem>
                            {roles.map((r) => (
                                <SelectItem key={r} value={r}>
                                    {roleLabel(r)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {!limited && (
                        <Select value={filters.active ?? 'all'} onValueChange={(v) => visit({ active: v === 'all' ? undefined : v })}>
                            <SelectTrigger className="w-full sm:w-40" aria-label="Filter by status">
                                <SelectValue placeholder="All statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All statuses</SelectItem>
                                <SelectItem value="1">Active</SelectItem>
                                <SelectItem value="0">Inactive</SelectItem>
                            </SelectContent>
                        </Select>
                    )}
                </Toolbar>

                <DataTable
                    caption="Staff"
                    columns={columns}
                    rows={staff.data}
                    getRowKey={(m) => m.id}
                    sort={{ key: filters.sort ?? 'name', dir: filters.dir ?? 'asc' }}
                    onSort={(sort, dir) => visit({ sort, dir })}
                    pagination={staff}
                    noun="staff members"
                    busy={busy}
                    actions={(m) => <RowActions label={`${m.name}`} actions={[{ label: 'View', href: `/staff/${m.id}` }]} />}
                    mobileCard={(m) => (
                        <div className="space-y-2">
                            <PersonCell name={m.name} secondary={limited ? null : m.email} />
                            <p className="text-sm">
                                {m.roles[0] ? roleLabel(m.roles[0].name) : 'No role'}
                                {m.staff_profile?.job_title ? ` · ${m.staff_profile.job_title}` : ''}
                            </p>
                            {!limited &&
                                (m.is_active ? (
                                    <StatusPill variant="active">Active</StatusPill>
                                ) : (
                                    <StatusPill variant="inactive">Inactive</StatusPill>
                                ))}
                        </div>
                    )}
                    empty={
                        hasFilters
                            ? {
                                  title: 'No staff match these filters',
                                  description: 'Try a different search or clear the filters.',
                                  onClearFilters: () => visit({ search: undefined, role: undefined, active: undefined }),
                              }
                            : {
                                  title: 'No staff members yet',
                                  description: 'Staff you add will appear here.',
                                  action: canManage ? (
                                      <Button asChild>
                                          <Link href="/staff/create">Add staff member</Link>
                                      </Button>
                                  ) : undefined,
                              }
                    }
                />
            </div>
        </AppLayout>
    );
}
