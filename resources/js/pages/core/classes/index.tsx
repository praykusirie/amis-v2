import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { FilterBar } from '@/components/filter-bar';
import { PageHeader } from '@/components/page-header';
import { SectionFilter } from '@/components/section-filter';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type SchoolClass, type Section } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    classes: SchoolClass[];
    sections: Pick<Section, 'id' | 'name'>[];
    filters: { section_id: number | null };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Classes', href: '/classes' }];

export default function ClassesIndex({ classes, sections, filters, canManage }: Props) {
    const { busy, visit } = useTableQuery('/classes', { section_id: filters.section_id });
    const [pending, setPending] = useState<SchoolClass | null>(null);
    const clear = () => visit({ section_id: undefined });

    const status = (c: SchoolClass) => <StatusPill variant={c.is_active ? 'active' : 'inactive'}>{c.is_active ? 'Active' : 'Inactive'}</StatusPill>;

    const columns: Column<SchoolClass>[] = [
        { id: 'class', header: 'Class', cell: (c) => <span className="font-medium">{c.display_name}</span> },
        { id: 'year_group', header: 'Year group', cell: (c) => c.year_group?.name ?? '—' },
        { id: 'section', header: 'Section', cell: (c) => c.year_group?.section?.name ?? '—' },
        { id: 'stream', header: 'Stream', cell: (c) => c.stream ?? '—' },
        { id: 'status', header: 'Status', cell: status },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Classes" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Classes"
                    description="Every class, by year group and stream."
                    action={
                        canManage && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/classes/create">Add class</Link>
                            </Button>
                        )
                    }
                />

                <ActionError errorKey="class" title="Could not delete the class" />

                <FilterBar hasActiveFilters={!!filters.section_id} onClear={clear} count={classes.length} noun="class" nounPlural="classes">
                    <SectionFilter sections={sections} value={filters.section_id} onChange={(id) => visit({ section_id: id })} />
                </FilterBar>

                <DataTable
                    caption="Classes"
                    columns={columns}
                    rows={classes}
                    getRowKey={(c) => c.id}
                    busy={busy}
                    actions={
                        canManage
                            ? (c) => (
                                  <RowActions
                                      label={c.display_name}
                                      actions={[
                                          { label: 'Edit', href: `/classes/${c.id}/edit` },
                                          { label: 'Delete', destructive: true, onSelect: () => setPending(c) },
                                      ]}
                                  />
                              )
                            : undefined
                    }
                    mobileCard={(c) => (
                        <div className="space-y-1">
                            <p className="font-medium">{c.display_name}</p>
                            <p className="text-muted-foreground text-sm">
                                {[c.year_group?.section?.name, c.stream && `Stream ${c.stream}`].filter(Boolean).join(' · ')}
                            </p>
                            <div className="pt-1">{status(c)}</div>
                        </div>
                    )}
                    empty={
                        filters.section_id
                            ? { title: 'No classes in this section', description: 'Try another section or clear the filter.', onClearFilters: clear }
                            : {
                                  title: 'No classes yet',
                                  description: 'Add a class so students and staff can be placed in it.',
                                  action: canManage ? (
                                      <Button asChild>
                                          <Link href="/classes/create">Add class</Link>
                                      </Button>
                                  ) : undefined,
                              }
                    }
                />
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
