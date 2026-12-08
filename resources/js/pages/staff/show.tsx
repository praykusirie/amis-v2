import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type StaffMember } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    staff: StaffMember;
    canManage: boolean;
}

function Field({ label, value }: { label: string; value: string | null | undefined }) {
    return (
        <div>
            <dt className="text-muted-foreground text-xs tracking-wide uppercase">{label}</dt>
            <dd className="mt-0.5 text-sm">{value ?? '—'}</dd>
        </div>
    );
}

export default function StaffShow({ staff, canManage }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Staff', href: '/staff' },
        { title: staff.name, href: `/staff/${staff.id}` },
    ];

    function handleDeactivate() {
        if (confirm(`Deactivate ${staff.name}? They will be logged out immediately.`)) {
            router.patch(`/staff/${staff.id}/deactivate`);
        }
    }

    function handleReactivate() {
        if (confirm(`Reactivate ${staff.name}?`)) {
            router.patch(`/staff/${staff.id}/reactivate`);
        }
    }

    function handleResend() {
        if (confirm(`Resend set-password email to ${staff.email}?`)) {
            router.post(`/staff/${staff.id}/resend-set-password`);
        }
    }

    const p = staff.staff_profile;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={staff.name} />

            <div className="px-4 py-6 sm:px-6">
                <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">{staff.name}</h1>
                        <p className="text-muted-foreground text-sm">{staff.email}</p>
                        <div className="mt-1 flex gap-2">
                            {staff.roles.map((r) => (
                                <Badge key={r.name} variant="outline">
                                    {r.name.replace(/_/g, ' ')}
                                </Badge>
                            ))}
                            {staff.is_active ? <Badge variant="default">Active</Badge> : <Badge variant="secondary">Inactive</Badge>}
                        </div>
                    </div>

                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/staff/${staff.id}/edit`}>Edit</Link>
                            </Button>
                            {staff.is_active ? (
                                <Button variant="outline" size="sm" className="text-destructive" onClick={handleDeactivate}>
                                    Deactivate
                                </Button>
                            ) : (
                                <Button variant="outline" size="sm" onClick={handleReactivate}>
                                    Reactivate
                                </Button>
                            )}
                            <Button variant="outline" size="sm" onClick={handleResend}>
                                Resend set-password
                            </Button>
                        </div>
                    )}
                </div>

                {/* Profile details */}
                <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="Staff number" value={p?.staff_number} />
                    <Field label="Phone" value={p?.phone} />
                    <Field label="Job title" value={p?.job_title} />
                    <Field label="Department" value={p?.department} />
                    <Field label="Employment type" value={p?.employment_type ? p.employment_type.replace(/_/g, ' ') : null} />
                    <Field label="Date joined" value={p?.date_joined} />
                    <Field label="Emergency contact" value={p?.emergency_contact_name} />
                    <Field label="Emergency phone" value={p?.emergency_contact_phone} />
                </dl>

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
            </div>
        </AppLayout>
    );
}
