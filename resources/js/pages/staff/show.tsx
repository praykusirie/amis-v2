import { ConfirmDialog } from '@/components/confirm-dialog';
import AccessHistoryList from '@/components/identity/access-history-list';
import UserPermissionsPanel from '@/components/identity/user-permissions-panel';
import UserRolesPanel from '@/components/identity/user-roles-panel';
import { StatusPill } from '@/components/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { roleLabel } from '@/lib/roles';
import {
    type AccessHistoryEntry,
    type BreadcrumbItem,
    type LimitedStaffMember,
    type PermissionCatalog,
    type PermissionSource,
    type StaffMember,
} from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

interface SharedProps {
    accessHistory: AccessHistoryEntry[];
    assignableRoles: string[];
    permissionVersion: string;
    canManage: boolean;
    canManageUserPermissions: boolean;
    permissionCatalog?: PermissionCatalog;
    permissionDescriptions?: Record<string, string>;
    pinnedPermissions?: string[];
    viewerIsSuperAdmin?: boolean;
    viewerIsAdmin?: boolean;
    userPermissionSources?: Record<string, PermissionSource>;
    sensitivePermissions?: string[];
}

type Props = SharedProps & ({ limited: false; staff: StaffMember } | { limited: true; staff: LimitedStaffMember });

function Field({ label, value }: { label: string; value: string | null | undefined }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs tracking-wide uppercase">{label}</dt>
            <dd className="mt-0.5 text-sm">{value ?? '—'}</dd>
        </div>
    );
}

export default function StaffShow(props: Props) {
    const { staff, canManage } = props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Staff', href: '/staff' },
        { title: staff.name, href: `/staff/${staff.id}` },
    ];

    const [confirming, setConfirming] = useState<'deactivate' | 'reactivate' | 'resend' | null>(null);

    const p = props.limited ? null : props.staff.staff_profile;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={staff.name} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">{staff.name}</h1>
                        <p className="text-muted-foreground text-sm">
                            {props.limited ? (props.staff.staff_profile.job_title ?? '—') : props.staff.email}
                        </p>
                        <div className="mt-1 flex gap-2">
                            {staff.roles.map((r) => (
                                <Badge key={r.name} variant="outline">
                                    {roleLabel(r.name)}
                                </Badge>
                            ))}
                            {!props.limited &&
                                (props.staff.is_active ? (
                                    <StatusPill variant="active">Active</StatusPill>
                                ) : (
                                    <StatusPill variant="inactive">Inactive</StatusPill>
                                ))}
                        </div>
                    </div>

                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/staff/${staff.id}/edit`}>Edit</Link>
                            </Button>
                            {!props.limited && props.staff.is_active ? (
                                <Button variant="outline" size="sm" className="text-destructive" onClick={() => setConfirming('deactivate')}>
                                    Deactivate
                                </Button>
                            ) : (
                                <Button variant="outline" size="sm" onClick={() => setConfirming('reactivate')}>
                                    Reactivate
                                </Button>
                            )}
                            <Button variant="outline" size="sm" onClick={() => setConfirming('resend')}>
                                Resend set-password
                            </Button>
                        </div>
                    )}
                </div>

                {/* Profile details: not sent to limited viewers */}
                {!props.limited && (
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Field label="Staff number" value={p?.staff_number} />
                        <Field label="Phone" value={p?.phone} />
                        <Field label="Job title" value={p?.job_title} />
                        <Field label="Department" value={p?.department} />
                        <Field label="Employment type" value={p?.employment_type ? roleLabel(p.employment_type) : null} />
                        <Field label="Date joined" value={p?.date_joined} />
                        <Field label="Emergency contact" value={p?.emergency_contact_name} />
                        <Field label="Emergency phone" value={p?.emergency_contact_phone} />
                    </dl>
                )}

                {/* Sections */}
                {staff.sections.length > 0 && (
                    <div className="mt-6">
                        <h2 className="mb-2 text-sm font-medium">Sections</h2>
                        <div className="flex flex-wrap gap-1">
                            {staff.sections.map((s) => (
                                <Badge key={s.id} variant="secondary">
                                    {s.name}
                                </Badge>
                            ))}
                        </div>
                    </div>
                )}

                {props.assignableRoles.length > 0 && (
                    <UserRolesPanel
                        staffId={staff.id}
                        heldRoles={staff.roles.map((r) => r.name)}
                        assignableRoles={props.assignableRoles}
                        version={props.permissionVersion}
                    />
                )}

                {props.canManageUserPermissions && props.permissionCatalog && props.userPermissionSources && (
                    <UserPermissionsPanel
                        staffId={staff.id}
                        catalog={props.permissionCatalog}
                        descriptions={props.permissionDescriptions ?? {}}
                        pinned={props.pinnedPermissions ?? []}
                        viewerIsSuperAdmin={props.viewerIsSuperAdmin ?? false}
                        viewerIsAdmin={props.viewerIsAdmin ?? false}
                        sources={props.userPermissionSources}
                        sensitive={props.sensitivePermissions ?? []}
                        version={props.permissionVersion}
                    />
                )}

                <AccessHistoryList entries={props.accessHistory} />

                <ConfirmDialog
                    open={confirming === 'deactivate'}
                    onOpenChange={(o) => !o && setConfirming(null)}
                    title={`Deactivate ${staff.name}?`}
                    description="They will be logged out immediately and cannot sign in until you reactivate them."
                    confirmLabel="Deactivate"
                    cancelLabel="Keep active"
                    destructive
                    onConfirm={() => inertiaAction('patch', `/staff/${staff.id}/deactivate`)}
                />
                <ConfirmDialog
                    open={confirming === 'reactivate'}
                    onOpenChange={(o) => !o && setConfirming(null)}
                    title={`Reactivate ${staff.name}?`}
                    description="They will be able to sign in again."
                    confirmLabel="Reactivate"
                    cancelLabel="Keep inactive"
                    onConfirm={() => inertiaAction('patch', `/staff/${staff.id}/reactivate`)}
                />
                <ConfirmDialog
                    open={confirming === 'resend'}
                    onOpenChange={(o) => !o && setConfirming(null)}
                    title="Resend set-password email?"
                    description={props.limited ? '' : `An email with a new set-password link will be sent to ${props.staff.email}.`}
                    confirmLabel="Send email"
                    onConfirm={() => (props.limited ? undefined : inertiaAction('post', `/staff/${staff.id}/resend-set-password`))}
                />
            </div>
        </AppLayout>
    );
}
