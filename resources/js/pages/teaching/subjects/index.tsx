import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type BreadcrumbItem, type Section, type Subject } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CircleCheck, CirclePlus, ListChecks } from 'lucide-react';
import { useState } from 'react';

interface Props {
    subjects: Subject[];
    sections: Section[];
    filters: { section_id: string | null };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Subjects', href: '/subjects' }];

export default function SubjectsIndex({ subjects, sections, filters, canManage }: Props) {
    const { busy, visit } = useTableQuery('/subjects', { section_id: filters.section_id });
    const [deactivating, setDeactivating] = useState<Subject | null>(null);
    const clear = () => visit({ section_id: undefined });
    const activeCount = subjects.filter((s) => s.is_active).length;
    const optionalCount = subjects.filter((s) => s.is_optional).length;

    const columns: Column<Subject>[] = [
        { id: 'name', header: 'Name', cell: (s) => <span className="font-medium">{s.name}</span> },
        { id: 'code', header: 'Code', cell: (s) => (s.code ? <code className="text-xs">{s.code}</code> : '—') },
        { id: 'section', header: 'Section', cell: (s) => s.section?.name ?? '—' },
        { id: 'type', header: 'Type', cell: (s) => s.subject_type ?? '—' },
        { id: 'optional', header: 'Optional', cell: (s) => (s.is_optional ? <Badge variant="outline">Optional</Badge> : '—') },
        {
            id: 'status',
            header: 'Status',
            cell: (s) => (s.is_active ? <StatusPill variant="active">Active</StatusPill> : <StatusPill variant="inactive">Inactive</StatusPill>),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Subjects" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Subjects"
                    description="What is taught in each section."
                    action={
                        canManage && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/subjects/create">
                                    <CirclePlus aria-hidden /> Add subject
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Subjects"
                        value={subjects.length}
                        icon={BookOpen}
                        tone="brand"
                        hint={filters.section_id ? 'In the chosen section' : 'In every section you can see'}
                    />
                    <StatCard label="Active" value={activeCount} icon={CircleCheck} tone="success" hint="Can be assigned" />
                    <StatCard label="Optional" value={optionalCount} icon={ListChecks} tone="info" hint="Students choose these" />
                </div>

                <ListCard
                    toolbar={
                        <div className="flex flex-wrap items-center gap-3">
                            <Select value={filters.section_id ?? 'all'} onValueChange={(v) => visit({ section_id: v === 'all' ? undefined : v })}>
                                <SelectTrigger className="w-full sm:w-56" aria-label="Filter by section">
                                    <SelectValue placeholder="All sections" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All sections</SelectItem>
                                    {sections.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {filters.section_id && (
                                <Button variant="ghost" onClick={clear} className="max-md:h-11">
                                    Clear filters
                                </Button>
                            )}
                            <p className="text-muted-foreground text-sm sm:ml-auto" role="status">
                                {subjects.length} {subjects.length === 1 ? 'subject' : 'subjects'}
                            </p>
                        </div>
                    }
                >
                    <DataTable
                        flush
                        caption="Subjects"
                        columns={columns}
                        rows={subjects}
                        getRowKey={(s) => s.id}
                        busy={busy}
                        actions={
                            canManage
                                ? (s) => (
                                      <RowActions
                                          label={s.name}
                                          actions={[
                                              { label: 'Edit', href: `/subjects/${s.id}/edit` },
                                              ...(s.is_active
                                                  ? [{ label: 'Deactivate', destructive: true, onSelect: () => setDeactivating(s) }]
                                                  : []),
                                          ]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(s) => (
                            <div className="space-y-1">
                                <p className="font-medium">{s.name}</p>
                                <p className="text-muted-foreground text-sm">
                                    {[s.code, s.section?.name, s.subject_type].filter(Boolean).join(' · ')}
                                </p>
                                <div className="flex flex-wrap gap-2 pt-1">
                                    {s.is_optional && <Badge variant="outline">Optional</Badge>}
                                    {s.is_active ? (
                                        <StatusPill variant="active">Active</StatusPill>
                                    ) : (
                                        <StatusPill variant="inactive">Inactive</StatusPill>
                                    )}
                                </div>
                            </div>
                        )}
                        empty={
                            filters.section_id
                                ? {
                                      title: 'No subjects in this section',
                                      description: 'Try another section or clear the filter.',
                                      onClearFilters: clear,
                                  }
                                : {
                                      title: 'No subjects yet',
                                      description: 'Add the first subject to start building timetables and assignments.',
                                      action: canManage ? (
                                          <Button asChild>
                                              <Link href="/subjects/create">
                                                  <CirclePlus aria-hidden /> Add subject
                                              </Link>
                                          </Button>
                                      ) : undefined,
                                  }
                        }
                    />
                </ListCard>

                <ConfirmDialog
                    open={!!deactivating}
                    onOpenChange={(o) => !o && setDeactivating(null)}
                    title={`Deactivate ${deactivating?.name ?? 'subject'}?`}
                    description="It will no longer appear in assignments. You can reactivate it later."
                    confirmLabel="Deactivate"
                    cancelLabel="Keep active"
                    destructive
                    onConfirm={() => inertiaAction('post', `/subjects/${deactivating!.id}/deactivate`)}
                />
            </div>
        </AppLayout>
    );
}
