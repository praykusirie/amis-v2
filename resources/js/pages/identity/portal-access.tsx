import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Paginated } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Clock, KeyRound, MailCheck, UserCheck, Users } from 'lucide-react';

type State = 'none' | 'invited' | 'never' | 'active';
type Filter = 'all' | 'none' | 'invited' | 'never' | 'active';

interface Row {
    id: number;
    name: string;
    children: number;
    has_contact: boolean;
    state: State;
    last_login: string | null;
}

interface Props {
    guardians: Paginated<Row>;
    counts: Record<Filter, number>;
    filters: { state: Filter | null; search: string };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Parent portal access', href: '/portal-access' }];

const PILL = {
    none: { variant: 'inactive', label: 'Not invited' },
    invited: { variant: 'pending', label: 'Invited' },
    never: { variant: 'warning', label: 'Never signed in' },
    active: { variant: 'success', label: 'Signed in' },
} as const;

export default function PortalAccessIndex({ guardians, counts, filters }: Props) {
    const { busy, visit } = useTableQuery('/portal-access', { state: filters.state ?? undefined, search: filters.search });
    const state = filters.state ?? 'all';

    const columns: Column<Row>[] = [
        { id: 'name', header: 'Guardian', cell: (r) => <span className="font-medium">{r.name}</span> },
        { id: 'children', header: 'Pupils', cell: (r) => r.children },
        {
            id: 'state',
            header: 'Portal',
            cell: (r) => <StatusPill variant={PILL[r.state].variant}>{PILL[r.state].label}</StatusPill>,
        },
        { id: 'contact', header: 'Contact on file', cell: (r) => (r.has_contact ? 'Yes' : 'None, add one first') },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Parent portal access" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Parent portal access"
                    description="Who can sign in to the parent portal, who is invited, and who still needs an invitation."
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard label="Guardians" value={counts.all} icon={Users} tone="info" hint="With a current pupil, in your scope" />
                    <StatCard label="Account open" value={counts.active + counts.never} icon={UserCheck} tone="success" hint="Can sign in" />
                    <StatCard label="Never signed in" value={counts.never} icon={Clock} tone="warning" hint="Account open, not used yet" />
                    <StatCard label="Invited" value={counts.invited} icon={MailCheck} tone="brand" hint="Waiting to open an account" />
                </div>

                <ListCard
                    chips={
                        <QuickChips
                            label="Portal"
                            value={state}
                            onChange={(key) => visit({ state: key === 'all' ? undefined : key })}
                            chips={[
                                { key: 'all', label: 'All', count: counts.all },
                                { key: 'none', label: 'Not invited', count: counts.none },
                                { key: 'invited', label: 'Invited', count: counts.invited },
                                { key: 'never', label: 'Never signed in', count: counts.never },
                                { key: 'active', label: 'Account open', count: counts.active },
                            ]}
                        />
                    }
                >
                    <DataTable
                        flush
                        caption="Parent portal access"
                        columns={columns}
                        rows={guardians.data}
                        getRowKey={(r) => r.id}
                        busy={busy}
                        pagination={guardians}
                        noun="guardians"
                        actions={(r) => (
                            <RowActions
                                label={r.name}
                                actions={[{ label: 'Open access', icon: KeyRound, onSelect: () => router.get(`/guardians/${r.id}/edit`) }]}
                            />
                        )}
                        mobileCard={(r) => (
                            <div className="space-y-2">
                                <p className="font-medium">{r.name}</p>
                                <p className="text-muted-foreground text-sm">{r.children} pupil(s)</p>
                                <StatusPill variant={PILL[r.state].variant}>{PILL[r.state].label}</StatusPill>
                            </div>
                        )}
                        empty={{
                            title: 'No guardians here',
                            description: 'Guardians linked to a current pupil in your scope appear here.',
                            onClearFilters: state === 'all' ? undefined : () => visit({ state: undefined }),
                        }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
