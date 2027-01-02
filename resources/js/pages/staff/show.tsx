import { ConfirmDialog } from '@/components/confirm-dialog';
import AccessHistoryList from '@/components/identity/access-history-list';
import UserPermissionsPanel from '@/components/identity/user-permissions-panel';
import UserRolesPanel from '@/components/identity/user-roles-panel';
import UserSectionsCard from '@/components/identity/user-sections-card';
import { PageHeader } from '@/components/page-header';
import { PersonAvatar } from '@/components/person-avatar';
import { StatusPill } from '@/components/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { type PermissionRefusals } from '@/lib/permission-preview';
import { roleLabel } from '@/lib/roles';
import {
    type AccessHistoryEntry,
    type BreadcrumbItem,
    type LimitedStaffMember,
    type PermissionCatalog,
    type PermissionSource,
    type SectionsCardData,
    type StaffMember,
} from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Mail, Pencil, UserCheck, UserMinus } from 'lucide-react';
import { useState } from 'react';

interface SharedProps {
    accessHistory: AccessHistoryEntry[];
    assignableRoles: string[];
    permissionVersion: string;
    canManage: boolean;
    hasPhoto: boolean;
    canManageUserPermissions: boolean;
    permissionCatalog?: PermissionCatalog;
    permissionDescriptions?: Record<string, string>;
    pinnedPermissions?: string[];
    viewerIsSuperAdmin?: boolean;
    viewerIsAdmin?: boolean;
    userPermissionSources?: Record<string, PermissionSource>;
    sensitivePermissions?: string[];
    permissionRefusals?: PermissionRefusals;
    /** Why a leader sees no panel for a head or deputy (admin-only accounts). */
    permissionPanelNote?: string | null;
    /** The Sections card (only when the viewer may change this person's sections) or the reason there is none. */
    sectionsCard?: SectionsCardData | null;
    sectionsNote?: string | null;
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
                <PageHeader
                    title="Staff profile"
                    action={
                        canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button asChild className="max-md:h-11">
                                    <Link href={`/staff/${staff.id}/edit`}>
                                        <Pencil aria-hidden /> Edit staff
                                    </Link>
                                </Button>
                                {!props.limited && props.staff.is_active ? (
                                    <Button variant="outline" className="text-destructive max-md:h-11" onClick={() => setConfirming('deactivate')}>
                                        <UserMinus aria-hidden /> Deactivate
                                    </Button>
                                ) : (
                                    <Button variant="outline" className="max-md:h-11" onClick={() => setConfirming('reactivate')}>
                                        <UserCheck aria-hidden /> Reactivate
                                    </Button>
                                )}
                                <Button variant="outline" className="max-md:h-11" onClick={() => setConfirming('resend')}>
                                    <Mail aria-hidden /> Resend set-password
                                </Button>
                            </div>
                        )
                    }
                />

                <Card className="mb-6">
                    <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                        <PersonAvatar name={staff.name} photo={{ kind: 'staff', id: staff.id, has: props.hasPhoto }} size="lg" />
                        <div className="min-w-0 flex-1 space-y-2">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-2xl font-bold tracking-tight">{staff.name}</h2>
                                {!props.limited &&
                                    (props.staff.is_active ? (
                                        <StatusPill variant="active">Active</StatusPill>
                                    ) : (
                                        <StatusPill variant="inactive">Inactive</StatusPill>
                                    ))}
                            </div>
                            <p className="text-muted-foreground text-sm">
                                {props.limited ? (props.staff.staff_profile.job_title ?? '—') : props.staff.email}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {staff.roles.map((r) => (
                                    <Badge key={r.name} variant="outline">
                                        {roleLabel(r.name)}
                                    </Badge>
                                ))}
                                {staff.sections.map((sec) => (
                                    <Badge key={sec.id} variant="secondary">
                                        {sec.name}
                                    </Badge>
                                ))}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Profile details: not sent to limited viewers */}
                {!props.limited && (
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle className="text-base">Staff details</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Field label="Staff number" value={p?.staff_number} />
                                <Field label="Phone" value={p?.phone} />
                                <Field label="Job title" value={p?.job_title} />
                                <Field label="Department" value={p?.department} />
                                <Field label="Employment type" value={p?.employment_type ? roleLabel(p.employment_type) : null} />
                                <Field label="Date joined" value={p?.date_joined} />
                                <Field label="Emergency contact" value={p?.emergency_contact_name} />
                                <Field label="Emergency phone" value={p?.emergency_contact_phone} />
                            </dl>
                        </CardContent>
                    </Card>
                )}

                {props.assignableRoles.length > 0 && (
                    <UserRolesPanel
                        staffId={staff.id}
                        heldRoles={staff.roles.map((r) => r.name)}
                        assignableRoles={props.assignableRoles}
                        version={props.permissionVersion}
                    />
                )}

                {props.sectionsCard ? (
                    <UserSectionsCard key={props.sectionsCard.version} staffId={staff.id} staffName={staff.name} card={props.sectionsCard} />
                ) : (
                    props.sectionsNote && (
                        <section className="bg-card mt-8 rounded-xl border p-4">
                            <h2 className="text-sm font-medium">Sections</h2>
                            <p className="text-muted-foreground mt-1 text-sm">{props.sectionsNote}</p>
                        </section>
                    )
                )}

                {props.canManageUserPermissions && props.permissionCatalog && props.userPermissionSources && (
                    <UserPermissionsPanel
                        staffId={staff.id}
                        staffName={staff.name}
                        refusals={props.permissionRefusals}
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

                {!props.canManageUserPermissions && props.permissionPanelNote && (
                    <section className="bg-card mt-8 rounded-xl border p-4">
                        <h2 className="text-sm font-medium">Permissions</h2>
                        <p className="text-muted-foreground mt-1 text-sm">{props.permissionPanelNote}</p>
                    </section>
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
