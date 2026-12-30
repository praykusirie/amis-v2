import { ActionError } from '@/components/action-error';
import { ColumnMenu, useColumnVisibility } from '@/components/column-menu';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { EmptyState } from '@/components/empty-state';
import { FilterPopover } from '@/components/filter-popover';
import { IconTile } from '@/components/icon-tile';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { SavedViewsMenu, type SavedView } from '@/components/saved-views-menu';
import { SectionFilter } from '@/components/section-filter';
import { SortMenu } from '@/components/sort-menu';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ViewToggle, type ListView } from '@/components/view-toggle';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { downloadCsv } from '@/lib/csv';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type SchoolClass, type Section } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CircleCheck, CirclePlus, CircleSlash, Download, Eye, Pencil, School, Search, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type Status = 'all' | 'active' | 'inactive';

interface Props {
    savedViews: SavedView[];
    classes: SchoolClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    listState: { status: Status; q: string };
    counts: { all: number; active: number; inactive: number };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Classes', href: '/classes' }];

const COLUMN_OPTIONS = [
    { id: 'year_group', label: 'Year group' },
    { id: 'section', label: 'Section' },
    { id: 'stream', label: 'Stream' },
    { id: 'status', label: 'Status' },
];

const SORT_OPTIONS = [
    { value: 'class', label: 'Class (default)' },
    { value: 'status', label: 'Status, active first' },
    { value: 'name_desc', label: 'Name, Z to A' },
];

/** Short code for the tile: "Year 1A" gives "1A", "Nursery" gives "N". */
const tileCode = (name: string) => (/^Year\s+/i.test(name) ? name.replace(/^Year\s+/i, '') : name.charAt(0)).slice(0, 3).toUpperCase();

export default function ClassesIndex({ classes, sections, filters, listState, counts, canManage, savedViews }: Props) {
    const { busy, visit } = useTableQuery('/classes', { section_id: filters.section_id, status: listState.status, q: listState.q });
    const [pending, setPending] = useState<SchoolClass | null>(null);
    const [search, setSearch] = useState(listState.q);
    const [view, setView] = useState<ListView>('table');
    const [sort, setSort] = useState('class');
    const [draftSection, setDraftSection] = useState<string | undefined>(filters.section_id ? String(filters.section_id) : undefined);
    const [draftStatus, setDraftStatus] = useState<Status>(listState.status);
    const columnState = useColumnVisibility('classes-columns', COLUMN_OPTIONS);

    // Debounced search lives in the URL, so refresh and back/forward keep it.
    useEffect(() => {
        if (search === listState.q) return;
        const t = setTimeout(() => visit({ q: search || undefined }), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- react to typing only
    }, [search]);
    useEffect(() => setSearch(listState.q), [listState.q]);
    useEffect(() => {
        setDraftSection(filters.section_id ? String(filters.section_id) : undefined);
        setDraftStatus(listState.status);
    }, [filters.section_id, listState.status]);

    const activeFilters = (filters.section_id ? 1 : 0) + (listState.status !== 'all' ? 1 : 0) + (listState.q ? 1 : 0);
    const clearAll = () => {
        setSearch('');
        visit({ section_id: undefined, status: undefined, q: undefined });
    };

    const rows = useMemo(() => {
        const list = [...classes];
        if (sort === 'status') list.sort((a, b) => Number(b.is_active) - Number(a.is_active));
        if (sort === 'name_desc') list.sort((a, b) => b.display_name.localeCompare(a.display_name));
        return list;
    }, [classes, sort]);

    const status = (c: SchoolClass) => <StatusPill variant={c.is_active ? 'active' : 'inactive'}>{c.is_active ? 'Active' : 'Inactive'}</StatusPill>;
    const showing = (id: string) => columnState.shown.includes(id);

    const allColumns: Column<SchoolClass>[] = [
        {
            id: 'class',
            header: 'Class',
            cell: (c) => (
                <div className="flex items-center gap-3">
                    <IconTile>{tileCode(c.display_name)}</IconTile>
                    <div>
                        <p className="font-semibold">{c.display_name}</p>
                        <p className="text-muted-foreground text-xs">{c.year_group?.section?.name ?? '—'}</p>
                    </div>
                </div>
            ),
        },
        { id: 'year_group', header: 'Year group', cell: (c) => c.year_group?.name ?? '—' },
        { id: 'section', header: 'Section', cell: (c) => c.year_group?.section?.name ?? '—' },
        { id: 'stream', header: 'Stream', cell: (c) => c.stream ?? '—' },
        { id: 'status', header: 'Status', cell: status },
    ];
    const columns = allColumns.filter((c) => c.id === 'class' || showing(c.id));

    const exportCsv = () =>
        downloadCsv(
            'classes.csv',
            ['Class', 'Year group', 'Section', 'Stream', 'Status'],
            rows.map((c) => [c.display_name, c.year_group?.name, c.year_group?.section?.name, c.stream, c.is_active ? 'Active' : 'Inactive']),
        );

    const rowActions = (c: SchoolClass) => (
        <IconRowActions
            label={c.display_name}
            actions={[
                { label: 'View details', icon: Eye, href: `/classes/${c.id}`, primary: true },
                ...(canManage
                    ? [
                          { label: 'Edit', icon: Pencil, href: `/classes/${c.id}/edit`, primary: true },
                          { label: 'Delete', icon: Trash2, destructive: true, onSelect: () => setPending(c) },
                      ]
                    : []),
            ]}
        />
    );

    const empty = activeFilters
        ? { title: 'No classes match', description: 'Try other filters or clear them.', onClearFilters: clearAll }
        : {
              title: 'No classes yet',
              description: 'Add a class so students and staff can be placed in it.',
              action: canManage ? (
                  <Button asChild>
                      <Link href="/classes/create">
                          <CirclePlus aria-hidden /> Add class
                      </Link>
                  </Button>
              ) : undefined,
          };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Classes" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Classes"
                    description="Every class, by year group and stream."
                    action={
                        <div className="flex flex-wrap gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" className="max-md:h-11">
                                        <Download className="size-4" aria-hidden />
                                        Export
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem onSelect={exportCsv}>Download CSV (rows shown)</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            {canManage && (
                                <Button asChild className="max-md:h-11">
                                    <Link href="/classes/create">
                                        <CirclePlus aria-hidden /> Add class
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Sections" value={sections.length} icon={BookOpen} tone="brand" hint="You can see" />
                    <StatCard
                        label="Classes"
                        value={counts.all}
                        icon={School}
                        tone="info"
                        hint={activeFilters ? 'Matching your filters' : 'All classes'}
                    />
                    <StatCard label="Active" value={counts.active} icon={CircleCheck} tone="success" hint="In use this year" />
                    <StatCard label="Inactive" value={counts.inactive} icon={CircleSlash} tone="warning" hint="Kept for history" />
                </div>

                <ActionError errorKey="class" title="Could not delete the class" />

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
                                    aria-label="Search classes"
                                    placeholder="Search class or stream"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-9 max-md:h-11"
                                />
                            </div>
                            <FilterPopover
                                activeCount={(filters.section_id ? 1 : 0) + (listState.status !== 'all' ? 1 : 0)}
                                matchText={`${counts.all} ${counts.all === 1 ? 'class matches' : 'classes match'}`}
                                onReset={() => {
                                    setDraftSection(undefined);
                                    setDraftStatus('all');
                                }}
                                onApply={() => visit({ section_id: draftSection, status: draftStatus === 'all' ? undefined : draftStatus })}
                            >
                                <div className="space-y-2">
                                    <Label>Section</Label>
                                    <SectionFilter sections={sections} value={draftSection} onChange={setDraftSection} className="w-full" />
                                </div>
                                <div className="space-y-2">
                                    <Label>Status</Label>
                                    <Select value={draftStatus} onValueChange={(v) => setDraftStatus(v as Status)}>
                                        <SelectTrigger className="w-full" aria-label="Filter by status">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">All</SelectItem>
                                            <SelectItem value="active">Active</SelectItem>
                                            <SelectItem value="inactive">Inactive</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </FilterPopover>
                            <SavedViewsMenu
                                page="classes"
                                views={savedViews}
                                current={{
                                    ...(filters.section_id ? { section_id: String(filters.section_id) } : {}),
                                    ...(listState.status !== 'all' ? { status: listState.status } : {}),
                                    ...(listState.q ? { q: listState.q } : {}),
                                }}
                                onApply={(f) => visit({ section_id: f.section_id, status: f.status, q: f.q })}
                            />
                            <ColumnMenu options={COLUMN_OPTIONS} shown={columnState.shown} onToggle={columnState.toggle} />
                            <div className="ml-auto flex items-center gap-2">
                                <SortMenu options={SORT_OPTIONS} value={sort} onChange={setSort} />
                                <ViewToggle value={view} onChange={setView} />
                            </div>
                        </div>
                    }
                    chips={
                        <div className="flex flex-wrap items-center gap-3">
                            <QuickChips
                                value={listState.status}
                                onChange={(key) => visit({ status: key === 'all' ? undefined : key })}
                                chips={[
                                    { key: 'all', label: 'All', count: counts.all },
                                    { key: 'active', label: 'Active', count: counts.active },
                                    { key: 'inactive', label: 'Inactive', count: counts.inactive },
                                ]}
                            />
                            {activeFilters > 0 && (
                                <Button variant="link" className="ml-auto px-0" onClick={clearAll}>
                                    Clear all
                                </Button>
                            )}
                        </div>
                    }
                    footer={
                        <>
                            <span role="status">
                                Showing {rows.length} of {counts.all} {counts.all === 1 ? 'class' : 'classes'}
                            </span>
                        </>
                    }
                >
                    {view === 'table' ? (
                        <DataTable
                            flush
                            caption="Classes"
                            columns={columns}
                            rows={rows}
                            getRowKey={(c) => c.id}
                            busy={busy}
                            actions={rowActions}
                            mobileCard={(c) => (
                                <div className="space-y-1">
                                    <p className="font-medium">{c.display_name}</p>
                                    <p className="text-muted-foreground text-sm">
                                        {[c.year_group?.section?.name, c.stream && `Stream ${c.stream}`].filter(Boolean).join(' · ')}
                                    </p>
                                    <div className="pt-1">{status(c)}</div>
                                </div>
                            )}
                            empty={empty}
                        />
                    ) : rows.length === 0 ? (
                        <div className="border-t p-4">
                            <EmptyState {...empty} />
                        </div>
                    ) : (
                        <ul className="grid gap-4 border-t p-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Classes">
                            {rows.map((c) => (
                                <li key={c.id}>
                                    <Card>
                                        <CardContent className="space-y-3 p-4">
                                            <div className="flex items-center gap-3">
                                                <IconTile>{tileCode(c.display_name)}</IconTile>
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate font-semibold">{c.display_name}</p>
                                                    <p className="text-muted-foreground text-sm">{c.year_group?.section?.name ?? '—'}</p>
                                                </div>
                                                {status(c)}
                                            </div>
                                            {rowActions(c)}
                                        </CardContent>
                                    </Card>
                                </li>
                            ))}
                        </ul>
                    )}
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Delete class ${pending?.display_name ?? ''}?`}
                description="This removes the class for good. It can only be deleted while it has no students enrolled."
                confirmLabel="Delete class"
                cancelLabel="Keep class"
                destructive
                onConfirm={() => inertiaAction('delete', `/classes/${pending!.id}`)}
            />
        </AppLayout>
    );
}
