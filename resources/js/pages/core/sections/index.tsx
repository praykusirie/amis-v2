import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type Section } from '@/types';
import { Head } from '@inertiajs/react';
import { CircleCheck, CircleSlash, Layers, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    sections: Section[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Sections', href: '/sections' }];

export default function SectionsIndex({ sections, canManage }: Props) {
    const [pending, setPending] = useState<Section | null>(null);
    const activeCount = sections.filter((s) => s.is_active).length;

    const columns: Column<Section>[] = [
        { id: 'name', header: 'Name', cell: (s) => <span className="font-medium">{s.name}</span> },
        { id: 'code', header: 'Code', cell: (s) => <code className="text-xs">{s.code}</code> },
        { id: 'order', header: 'Order', align: 'right', cell: (s) => s.sort_order },
        {
            id: 'status',
            header: 'Status',
            cell: (s) => <StatusPill variant={s.is_active ? 'active' : 'inactive'}>{s.is_active ? 'Active' : 'Inactive'}</StatusPill>,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sections" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader title="Sections" description="The school stages that year groups, classes and staff are grouped under." />

                <ActionError errorKey="section" title="Could not delete the section" />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard label="Sections" value={sections.length} icon={Layers} tone="brand" hint="School stages you can see" />
                    <StatCard label="Active" value={activeCount} icon={CircleCheck} tone="success" hint="In use this year" />
                    <StatCard label="Inactive" value={sections.length - activeCount} icon={CircleSlash} tone="warning" hint="Kept for history" />
                </div>

                <ListCard
                    footer={
                        <span role="status">
                            Showing {sections.length} {sections.length === 1 ? 'section' : 'sections'}
                        </span>
                    }
                >
                    <DataTable
                        flush
                        caption="Sections"
                        columns={columns}
                        rows={sections}
                        getRowKey={(s) => s.id}
                        actions={
                            canManage
                                ? (s) => (
                                      <IconRowActions
                                          label={s.name}
                                          actions={[
                                              { label: 'Edit', icon: Pencil, href: `/sections/${s.id}/edit`, primary: true },
                                              { label: 'Delete', icon: Trash2, destructive: true, onSelect: () => setPending(s) },
                                          ]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(s) => (
                            <div className="space-y-1">
                                <p className="font-medium">{s.name}</p>
                                <p className="text-muted-foreground text-sm">
                                    <code className="text-xs">{s.code}</code> · Order {s.sort_order}
                                </p>
                                <div className="pt-1">
                                    <StatusPill variant={s.is_active ? 'active' : 'inactive'}>{s.is_active ? 'Active' : 'Inactive'}</StatusPill>
                                </div>
                            </div>
                        )}
                        empty={{ title: 'No sections yet', description: 'Sections are created during school setup. Ask a super admin to add them.' }}
                    />
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Delete section ${pending?.name ?? ''}?`}
                description="This removes the section for good. It can only be deleted while it has no year groups or staff."
                confirmLabel="Delete section"
                cancelLabel="Keep section"
                destructive
                onConfirm={() => inertiaAction('delete', `/sections/${pending!.id}`)}
            />
        </AppLayout>
    );
}
