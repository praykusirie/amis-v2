import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { FilterPopover } from '@/components/filter-popover';
import { ImportButton } from '@/components/imports/import-dialog';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { QuickChips } from '@/components/quick-chips';
import { SavedViewsMenu, type SavedView } from '@/components/saved-views-menu';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { roleLabel } from '@/lib/roles';
import { type BreadcrumbItem, type Paginated, type StaffMember } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CirclePlus, Search, UserCheck, UserMinus, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    staff: Paginated<StaffMember>;
    roles: string[];
    filters: { search?: string; role?: string; active?: string; section_id?: string; sort?: string; dir?: 'asc' | 'desc' };
    counts: { all: number; active: number; inactive: number } | null;
    canManage: boolean;
    canImport: boolean;
    limited: boolean;
    savedViews: SavedView[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Staff', href: '/staff' }];

export default function StaffIndex({ staff, roles, filters, counts, canManage, canImport, limited, savedViews }: Props) {
    const { busy, visit } = useTableQuery('/staff', filters);
    const hasFilters = !!(filters.search || filters.role || filters.active);
    const [search, setSearch] = useState(filters.search ?? '');
    const [draftRole, setDraftRole] = useState(filters.role ?? 'all');
    const clear = () => {
        setSearch('');
        visit({ search: undefined, role: undefined, active: undefined });
    };

    // Debounced search lives in the URL, so refresh and back/forward keep it.
    useEffect(() => {
        if (search === (filters.search ?? '')) return;
        const t = setTimeout(() => visit({ search: search || undefined }), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- react to typing only
    }, [search]);
    useEffect(() => setSearch(filters.search ?? ''), [filters.search]);
    useEffect(() => setDraftRole(filters.role ?? 'all'), [filters.role]);
    const activeKey = filters.active === '1' ? 'active' : filters.active === '0' ? 'inactive' : 'all';

    // A limited viewer never receives email or status, so those columns do not exist for them.
    const columns: Column<StaffMember>[] = [
        {
            id: 'name',
            header: 'Name',
            sortKey: 'name',
            cell: (m) => <PersonCell name={m.name} secondary={limited ? null : m.email} photo={{ kind: 'staff', id: m.id, has: !!m.has_photo }} />,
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
                        (canManage || canImport) && (
                            <div className="flex flex-wrap gap-2">
                                {canImport && <ImportButton kind="staff" />}
                                {canManage && (
                                    <Button asChild className="max-md:h-11">
                                        <Link href="/staff/create">
                                            <CirclePlus aria-hidden /> Add staff member
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        )
                    }
                />

                {counts && (
                    <div className="mb-6 grid gap-4 sm:grid-cols-3">
                        <StatCard
                            label="Staff"
                            value={counts.all}
                            icon={Users}
                            tone="brand"
                            hint={hasFilters && !filters.active ? 'Matching your filters' : 'Everyone you can see'}
                        />
                        <StatCard label="Active" value={counts.active} icon={UserCheck} tone="success" hint="Can sign in" />
                        <StatCard label="Inactive" value={counts.inactive} icon={UserMinus} tone="warning" hint="Cannot sign in" />
                    </div>
                )}

                <ListCard
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative min-w-52 flex-1 sm:max-w-sm">
                                <Search
                                    className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                    aria-hidden
                                />
                                <Input
                                    type="search"
                                    aria-label={limited ? 'Search by name' : 'Search by name or email'}
                                    placeholder={limited ? 'Search by name' : 'Name or email'}
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-9 max-md:h-11"
                                />
                            </div>
                            <FilterPopover
                                activeCount={filters.role ? 1 : 0}
                                matchText={`${staff.total} ${staff.total === 1 ? 'staff member matches' : 'staff members match'}`}
                                onReset={() => setDraftRole('all')}
                                onApply={() => visit({ role: draftRole === 'all' ? undefined : draftRole })}
                            >
                                <div className="space-y-2">
                                    <Label>Role</Label>
                                    <Select value={draftRole} onValueChange={setDraftRole}>
                                        <SelectTrigger className="w-full" aria-label="Filter by role">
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
                                </div>
                            </FilterPopover>
                            <SavedViewsMenu
                                page="staff"
                                views={savedViews}
                                current={
                                    Object.fromEntries(Object.entries(filters).filter(([, v]) => typeof v === 'string' && v !== '')) as Record<
                                        string,
                                        string
                                    >
                                }
                                onApply={(f) =>
                                    visit({ search: f.search, role: f.role, active: f.active, section_id: f.section_id, sort: f.sort, dir: f.dir })
                                }
                            />
                        </div>
                    }
                    chips={
                        <div className="flex flex-wrap items-center gap-3">
                            {counts && (
                                <QuickChips
                                    value={activeKey}
                                    onChange={(key) => visit({ active: key === 'active' ? '1' : key === 'inactive' ? '0' : undefined })}
                                    chips={[
                                        { key: 'all', label: 'All', count: counts.all },
                                        { key: 'active', label: 'Active', count: counts.active },
                                        { key: 'inactive', label: 'Inactive', count: counts.inactive },
                                    ]}
                                />
                            )}
                            {hasFilters && (
                                <Button variant="link" className="ml-auto px-0" onClick={clear}>
                                    Clear all
                                </Button>
                            )}
                        </div>
                    }
                >
                    <DataTable
                        flush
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
                                <PersonCell
                                    name={m.name}
                                    secondary={limited ? null : m.email}
                                    photo={{ kind: 'staff', id: m.id, has: !!m.has_photo }}
                                />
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
                                      onClearFilters: clear,
                                  }
                                : {
                                      title: 'No staff members yet',
                                      description: 'Staff you add will appear here.',
                                      action: canManage ? (
                                          <Button asChild>
                                              <Link href="/staff/create">
                                                  <CirclePlus aria-hidden /> Add staff member
                                              </Link>
                                          </Button>
                                      ) : undefined,
                                  }
                        }
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
