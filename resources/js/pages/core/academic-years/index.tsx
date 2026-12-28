import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { inertiaAction } from '@/lib/inertia-action';
import { type AcademicYear, type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CalendarDays, CircleCheck, CirclePlus, Eye, Layers } from 'lucide-react';
import { useState } from 'react';

interface Props {
    academicYears: AcademicYear[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Academic Years', href: '/academic-years' }];

export default function AcademicYearsIndex({ academicYears, canManage }: Props) {
    const [target, setTarget] = useState<AcademicYear | null>(null);
    const current = academicYears.find((y) => y.is_current);

    const status = (y: AcademicYear) => <StatusPill variant={y.is_current ? 'active' : 'inactive'}>{y.is_current ? 'Current' : 'Past'}</StatusPill>;

    const columns: Column<AcademicYear>[] = [
        { id: 'year', header: 'Year', cell: (y) => <span className="font-medium">{y.year_label}</span> },
        { id: 'start', header: 'Starts', cell: (y) => formatDate(y.start_date) },
        { id: 'end', header: 'Ends', cell: (y) => formatDate(y.end_date) },
        { id: 'terms', header: 'Terms', align: 'right', cell: (y) => y.terms_count ?? 0 },
        { id: 'status', header: 'Status', cell: status },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Academic years" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Academic years"
                    description="The school years, and which one is current."
                    action={
                        canManage && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/academic-years/create">
                                    <CirclePlus aria-hidden /> Add academic year
                                </Link>
                            </Button>
                        )
                    }
                />

                <ActionError errorKey="year" title="Could not change the current year" />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard label="Academic years" value={academicYears.length} icon={CalendarDays} tone="brand" hint="Current and past" />
                    <StatCard label="Current year" value={current?.year_label ?? '—'} icon={CircleCheck} tone="success" hint="Set by an admin" />
                    <StatCard
                        label="Terms this year"
                        value={current?.terms_count ?? 0}
                        icon={Layers}
                        tone="info"
                        hint={current ? `In ${current.year_label}` : 'No current year'}
                    />
                </div>

                <ListCard>
                    <DataTable
                        flush
                        caption="Academic years"
                        columns={columns}
                        rows={academicYears}
                        getRowKey={(y) => y.id}
                        actions={(y) => (
                            <IconRowActions
                                label={y.year_label}
                                actions={[
                                    { label: 'View details', icon: Eye, href: `/academic-years/${y.id}`, primary: true },
                                    ...(canManage && !y.is_current
                                        ? [{ label: 'Set as current', icon: CircleCheck, onSelect: () => setTarget(y) }]
                                        : []),
                                ]}
                            />
                        )}
                        mobileCard={(y) => (
                            <div className="space-y-1">
                                <p className="font-medium">{y.year_label}</p>
                                <p className="text-muted-foreground text-sm">
                                    {formatDate(y.start_date)} to {formatDate(y.end_date)} · {y.terms_count ?? 0}{' '}
                                    {(y.terms_count ?? 0) === 1 ? 'term' : 'terms'}
                                </p>
                                <div className="pt-1">{status(y)}</div>
                            </div>
                        )}
                        empty={{
                            title: 'No academic years yet',
                            description: 'Add the first academic year to set up terms, classes and students.',
                            action: canManage ? (
                                <Button asChild>
                                    <Link href="/academic-years/create">
                                        <CirclePlus aria-hidden /> Add academic year
                                    </Link>
                                </Button>
                            ) : undefined,
                        }}
                    />
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!target}
                onOpenChange={(o) => !o && setTarget(null)}
                title={`Make ${target?.year_label ?? 'this year'} the current year?`}
                description={`${target?.year_label ?? 'This year'} becomes the current year for everyone at the school${
                    current ? `, replacing ${current.year_label}` : ''
                }. Earlier years cannot be made current again afterwards.`}
                confirmLabel={`Set ${target?.year_label ?? ''} as current`}
                cancelLabel={current ? `Keep ${current.year_label}` : 'Cancel'}
                onConfirm={() => inertiaAction('post', `/academic-years/${target!.id}/set-current`)}
            />
        </AppLayout>
    );
}
