import { ActionError } from '@/components/action-error';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { inertiaAction } from '@/lib/inertia-action';
import { roleLabel } from '@/lib/roles';
import { type BreadcrumbItem, type ClassStaff, type SchoolClass, type User } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPlus } from 'lucide-react';
import { useState } from 'react';

interface TeacherOption {
    id: number;
    name: string;
    email: string;
}

interface ClassWithSection extends Omit<SchoolClass, 'year_group'> {
    display_name: string;
    year_group: { id: number; name: string; section: { name: string } };
}

type StaffRow = ClassStaff & { user: User };

interface Props {
    schoolClass: ClassWithSection;
    staff: StaffRow[];
    teachers: TeacherOption[];
    canAssign: boolean;
}

export default function ClassStaffIndex({ schoolClass, staff, teachers, canAssign }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Class Staff', href: '/class-staff' },
        { title: schoolClass.display_name, href: `/classes/${schoolClass.id}/staff` },
    ];

    const { data, setData, post, errors, processing, reset } = useForm({
        user_id: '',
        role: 'homeroom' as 'homeroom' | 'assistant',
    });
    const [pending, setPending] = useState<StaffRow | null>(null);

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(`/classes/${schoolClass.id}/staff`, { preserveScroll: true, onSuccess: () => reset() });
    }

    const columns: Column<StaffRow>[] = [
        {
            id: 'name',
            header: 'Name',
            cell: (cs) => (
                <PersonCell
                    name={cs.user?.name ?? '—'}
                    secondary={cs.user?.email}
                    photo={cs.user ? { kind: 'staff', id: cs.user.id, has: !!cs.user.has_photo } : undefined}
                />
            ),
        },
        { id: 'role', header: 'Role', cell: (cs) => <Badge variant="outline">{roleLabel(cs.role)}</Badge> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Class staff — ${schoolClass.display_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={`Class staff: ${schoolClass.display_name}`}
                    description={`${schoolClass.year_group.section.name}. The homeroom and assistant teachers of this class.`}
                    action={
                        <Button variant="outline" asChild className="max-md:h-11">
                            <Link href="/class-staff">
                                <ArrowLeft aria-hidden /> All classes
                            </Link>
                        </Button>
                    }
                />

                <ActionError errorKey="staff" title="Could not change the class staff" />

                <div className="mb-6">
                    <DataTable
                        caption={`Staff of ${schoolClass.display_name}`}
                        columns={columns}
                        rows={staff}
                        getRowKey={(cs) => cs.id}
                        actions={
                            canAssign
                                ? (cs) => (
                                      <RowActions
                                          label={cs.user?.name ?? 'staff member'}
                                          actions={[{ label: 'Remove', destructive: true, onSelect: () => setPending(cs) }]}
                                      />
                                  )
                                : undefined
                        }
                        mobileCard={(cs) => (
                            <div className="space-y-2">
                                <PersonCell
                                    name={cs.user?.name ?? '—'}
                                    secondary={cs.user?.email}
                                    photo={cs.user ? { kind: 'staff', id: cs.user.id, has: !!cs.user.has_photo } : undefined}
                                />
                                <Badge variant="outline">{roleLabel(cs.role)}</Badge>
                            </div>
                        )}
                        empty={{
                            title: 'No staff assigned yet',
                            description: canAssign
                                ? 'Use the form below to assign a homeroom or assistant teacher.'
                                : 'Nobody is assigned to this class yet.',
                        }}
                    />
                </div>

                {canAssign && (
                    <Card className="max-w-lg">
                        <CardHeader>
                            <CardTitle>Assign a staff member</CardTitle>
                            <CardDescription>Choose a teacher and whether they are the homeroom or an assistant teacher.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submit} className="space-y-4">
                                <div className="space-y-1">
                                    <Label htmlFor="user_id">Teacher</Label>
                                    <Select value={data.user_id} onValueChange={(v) => setData('user_id', v)}>
                                        <SelectTrigger id="user_id" className="max-md:h-11">
                                            <SelectValue placeholder="Select teacher" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {teachers.map((t) => (
                                                <SelectItem key={t.id} value={String(t.id)}>
                                                    {t.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.user_id} />
                                </div>

                                <div className="space-y-1">
                                    <Label htmlFor="role">Role in this class</Label>
                                    <Select value={data.role} onValueChange={(v) => setData('role', v as 'homeroom' | 'assistant')}>
                                        <SelectTrigger id="role" className="max-md:h-11">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="homeroom">Homeroom</SelectItem>
                                            <SelectItem value="assistant">Assistant</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.role} />
                                </div>

                                <Button type="submit" disabled={processing} className="max-md:h-11">
                                    {processing ? (
                                        'Assigning…'
                                    ) : (
                                        <>
                                            <UserPlus aria-hidden /> Assign staff member
                                        </>
                                    )}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>

            <ConfirmDialog
                open={!!pending}
                onOpenChange={(o) => !o && setPending(null)}
                title={`Remove ${pending?.user?.name ?? 'this person'} from ${schoolClass.display_name}?`}
                description="They will no longer be listed as staff for this class. You can assign them again later."
                confirmLabel="Remove"
                cancelLabel="Keep assigned"
                destructive
                onConfirm={() => inertiaAction('delete', `/classes/${schoolClass.id}/staff/${pending!.id}`)}
            />
        </AppLayout>
    );
}
