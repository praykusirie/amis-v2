import { ConfirmDialog } from '@/components/confirm-dialog';
import { IconRowActions, type IconRowAction } from '@/components/data-table/icon-row-actions';
import { EmptyState } from '@/components/empty-state';
import ReasonField from '@/components/identity/reason-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { QuickChips, type QuickChip } from '@/components/quick-chips';
import { StatCard } from '@/components/stat-card';
import { StickyTable } from '@/components/sticky-table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TableBody, TableCell, TableHead, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { holdersBlock, holdersText, roleLevel } from '@/lib/role-levels';
import { type BreadcrumbItem, type RoleRow } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Copy, Lock, Pencil, Plus, ShieldCheck, Trash2, Users, UsersRound } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Props {
    roles: RoleRow[];
    canCreate: boolean;
    customRoleLimit: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Roles', href: '/roles' }];

export default function RolesIndex({ roles, canCreate, customRoleLimit }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [chip, setChip] = useState('all');
    const [search, setSearch] = useState('');
    const [deleting, setDeleting] = useState<RoleRow | null>(null);
    const [reason, setReason] = useState('');

    const custom = roles.filter((r) => !r.is_system);
    const unused = custom.filter((r) => r.holders === 0);
    const chips: QuickChip[] = [
        { key: 'all', label: 'All roles', count: roles.length },
        { key: 'custom', label: 'Custom', count: custom.length },
        { key: 'built_in', label: 'Built in', count: roles.length - custom.length },
        { key: 'unused', label: 'Nobody holds', count: roles.filter((r) => r.holders === 0).length },
    ];
    const term = search.trim().toLowerCase();
    const rows = useMemo(
        () =>
            roles.filter((r) => {
                if (chip === 'custom' && r.is_system) return false;
                if (chip === 'built_in' && !r.is_system) return false;
                if (chip === 'unused' && r.holders !== 0) return false;

                return term === '' || `${r.label} ${r.description ?? ''} ${r.name}`.toLowerCase().includes(term);
            }),
        [roles, chip, term],
    );

    function actions(role: RoleRow): IconRowAction[] {
        const list: IconRowAction[] = [];
        if (role.can_edit) list.push({ label: 'Edit role', icon: Pencil, href: `/roles/${role.name}/edit`, primary: true });
        if (role.can_edit_permissions)
            list.push({ label: 'Edit permissions', icon: ShieldCheck, href: `/role-permissions?role=${role.name}`, primary: !role.can_edit });
        if (canCreate) list.push({ label: 'Copy as new role', icon: Copy, href: `/roles/create?from=${role.name}` });
        if (role.can_edit) list.push({ label: 'Delete role', icon: Trash2, destructive: true, onSelect: () => openDelete(role) });

        return list;
    }

    function openDelete(role: RoleRow) {
        setReason('');
        setDeleting(role);
    }

    const blocked = deleting ? holdersBlock(deleting.holders) : null;

    function confirmDelete() {
        if (!deleting) return Promise.resolve();

        return new Promise<void>((resolve) => {
            router.delete(`/roles/${deleting.name}`, {
                data: { reason },
                preserveScroll: true,
                onFinish: () => resolve(),
            });
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Roles" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Roles"
                    description="Every role and who holds it. Built-in roles keep their names; you can add your own."
                    action={
                        canCreate && (
                            <Button asChild className="min-h-11">
                                <Link href="/roles/create">
                                    <Plus aria-hidden /> Create role
                                </Link>
                            </Button>
                        )
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard label="Roles you can see" value={roles.length} icon={UsersRound} />
                    <StatCard label={`Custom roles (up to ${customRoleLimit})`} value={custom.length} icon={ShieldCheck} tone="info" />
                    <StatCard label="Custom roles nobody holds" value={unused.length} icon={Users} tone="warning" />
                </div>

                {errors.role && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {errors.role}
                    </p>
                )}

                <ListCard
                    toolbar={
                        <Input
                            aria-label="Search roles"
                            placeholder="Search by name or description…"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="min-h-11 sm:max-w-sm"
                        />
                    }
                    chips={<QuickChips chips={chips} value={chip} onChange={setChip} label="Filter roles" />}
                    footer={
                        <span>
                            Showing {rows.length} of {roles.length}
                        </span>
                    }
                >
                    {rows.length === 0 ? (
                        <EmptyState
                            title="No roles found"
                            description="Nothing matches this search or filter."
                            onClearFilters={() => {
                                setSearch('');
                                setChip('all');
                            }}
                        />
                    ) : (
                        <StickyTable
                            caption="Roles"
                            className="rounded-none border-0 border-t"
                            header={
                                <TableRow>
                                    <TableHead>Role</TableHead>
                                    <TableHead>Level</TableHead>
                                    <TableHead className="text-right">Permissions</TableHead>
                                    <TableHead className="text-right">People</TableHead>
                                    <TableHead className="text-right">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            }
                        >
                            <TableBody>
                                {rows.map((role) => (
                                    <TableRow key={role.name}>
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                {role.is_system && (
                                                    <Lock className="text-muted-foreground size-4 shrink-0" aria-label="Built-in role" />
                                                )}
                                                <span className="font-medium">{role.label}</span>
                                                {role.managers_may_assign && <Badge variant="outline">Managers may assign</Badge>}
                                            </div>
                                            {role.description && <p className="text-muted-foreground mt-0.5 text-sm">{role.description}</p>}
                                        </TableCell>
                                        <TableCell>{roleLevel(role.rank).label}</TableCell>
                                        <TableCell className="text-right tabular-nums">{role.permission_count}</TableCell>
                                        <TableCell className="text-right tabular-nums">{holdersText(role.holders)}</TableCell>
                                        <TableCell>
                                            <IconRowActions actions={actions(role)} label={role.label} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </StickyTable>
                    )}
                </ListCard>
            </div>

            <ConfirmDialog
                open={!!deleting}
                onOpenChange={(o) => !o && setDeleting(null)}
                title={`Delete ${deleting?.label ?? 'role'}?`}
                description={blocked ?? 'The role is removed for good. Nobody holds it, so nobody loses access. This is recorded in the audit log.'}
                confirmLabel="Delete role"
                cancelLabel="Keep role"
                destructive
                confirmDisabled={!!blocked || reason.trim().length < 10}
                onConfirm={confirmDelete}
            >
                {!blocked && (
                    <ReasonField id="delete-role-reason" value={reason} onChange={setReason} error={errors.reason} hint="At least 10 characters." />
                )}
            </ConfirmDialog>
        </AppLayout>
    );
}
