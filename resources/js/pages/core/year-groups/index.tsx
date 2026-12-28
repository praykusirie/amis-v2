import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { FilterBar } from '@/components/filter-bar';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { SectionFilter } from '@/components/section-filter';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type Section, type YearGroup } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CircleCheck, CirclePlus, Layers, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    yearGroups: YearGroup[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Year Groups', href: '/year-groups' }];

export default function YearGroupsIndex({ yearGroups, sections, filters, canManage }: Props) {
    const { busy, visit } = useTableQuery('/year-groups', { section_id: filters.section_id });
    const [pending, setPending] = useState<YearGroup | null>(null);
    const clear = () => visit({ section_id: undefined });
    const activeCount = yearGroups.filter((yg) => yg.is_active).length;
    const streamCount = yearGroups.filter((yg) => yg.separate_stream).length;

    const status = (yg: YearGroup) => <StatusPill variant={yg.is_active ? 'active' : 'inactive'}>{yg.is_active ? 'Active' : 'Inactive'}</StatusPill>;

    const columns: Column<YearGroup>[] = [
        { id: 'name', header: 'Year group', cell: (yg) => <span className="font-medium">{yg.name}</span> },
        { id: 'section', header: 'Section', cell: (yg) => yg.section?.name ?? '—' },
        { id: 'streams', header: 'Streams', cell: (yg) => (yg.separate_stream ? <Badge variant="outline">Separate streams</Badge> : '—') },
        { id: 'order', header: 'Order', align: 'right', cell: (yg) => yg.sort_order },
        { id: 'status', header: 'Status', cell: status },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Year groups" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Year groups"
                    description="The year or grade levels in each section."
                    action={
                        canManage && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/year-groups/create">
                                    <CirclePlus aria-hidden /> Add year group
                                </Link>
                            </Button>
                        )
                    }
                />

                <ActionError errorKey="year_group" title="Could not delete the year group" />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Year groups"
                        value={yearGroups.length}
                        icon={BookOpen}
                        tone="brand"
                        hint={filters.section_id ? 'In the chosen section' : 'In every section you can see'}
                    />
                    <StatCard label="Active" value={activeCount} icon={CircleCheck} tone="success" hint="In use this year" />
                    <StatCard label="Separate streams" value={streamCount} icon={Layers} tone="info" hint="Classes split into streams" />
                </div>

                <FilterBar hasActiveFilters={!!filters.section_id} onClear={clear} count={yearGroups.length} noun="year group">
                    <SectionFilter sections={sections} value={filters.section_id} onChange={(id) => visit({ section_id: id })} />
                </FilterBar>

                <ListCard>
                    <DataTable
                        flush
                        caption="Year groups"
                        columns={columns}
                        rows={yearGroups}
                        getRowKey={(yg) => yg.id}
                        busy={busy}
                        actions={
                            canManage
                                ? (yg) => (
                                      <IconRowActions
                                          label={yg.name}
                                          actions={[
                                              { label: 'Edit', icon: Pencil, href: `/year-groups/${yg.id}/edit`, primary: true },
                                              { label: 'Delete', icon: Trash2, destructive: true, onSelect: () => setPending(yg) },
                                          ]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(yg) => (
                            <div className="space-y-1">
                                <p className="font-medium">{yg.name}</p>
                                <p className="text-muted-foreground text-sm">
                                    {[yg.section?.name, `Order ${yg.sort_order}`].filter(Boolean).join(' · ')}
                                </p>
                                <div className="flex flex-wrap gap-2 pt-1">
                                    {yg.separate_stream && <Badge variant="outline">Separate streams</Badge>}
                                    {status(yg)}
                                </div>
                            </div>
                        )}
                        empty={
                            filters.section_id
                                ? {
                                      title: 'No year groups in this section',
                                      description: 'Try another section or clear the filter.',
                                      onClearFilters: clear,
                                  }
                                : {
                                      title: 'No year groups yet',
                                      description: 'Add a year group before adding classes.',
                                      action: canManage ? (
                                          <Button asChild>
                                              <Link href="/year-groups/create">
                                                  <CirclePlus aria-hidden /> Add year group
                                              </Link>
                                          </Button>
                                      ) : undefined,
                                  }
                        }
                    />
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Delete year group ${pending?.name ?? ''}?`}
                description="This removes the year group for good. It can only be deleted while it has no classes."
                confirmLabel="Delete year group"
                cancelLabel="Keep year group"
                destructive
                onConfirm={() => inertiaAction('delete', `/year-groups/${pending!.id}`)}
            />
        </AppLayout>
    );
}
