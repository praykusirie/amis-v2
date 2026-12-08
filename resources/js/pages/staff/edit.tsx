import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type StaffMember } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    staff: StaffMember;
    canChangeEmail: boolean;
}

export default function StaffEdit({ staff, canChangeEmail }: Props) {
    const p = staff.staff_profile;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Staff', href: '/staff' },
        { title: staff.name, href: `/staff/${staff.id}` },
        { title: 'Edit', href: `/staff/${staff.id}/edit` },
    ];

    const { data, setData, patch, processing, errors } = useForm({
        name: staff.name,
        email: staff.email,
        staff_number: p?.staff_number ?? '',
        phone: p?.phone ?? '',
        job_title: p?.job_title ?? '',
        department: p?.department ?? '',
        employment_type: p?.employment_type ?? '',
        date_joined: p?.date_joined ?? '',
        emergency_contact_name: p?.emergency_contact_name ?? '',
        emergency_contact_phone: p?.emergency_contact_phone ?? '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/staff/${staff.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${staff.name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Edit {staff.name}</h1>

                <form onSubmit={submit} className="max-w-lg space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="name">Full name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="email">Email address</Label>
                        {canChangeEmail ? (
                            <>
                                <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                                <InputError message={errors.email} />
                            </>
                        ) : (
                            <p className="text-muted-foreground text-sm">{staff.email}</p>
                        )}
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="staff_number">Staff number</Label>
                        <Input id="staff_number" value={data.staff_number} onChange={(e) => setData('staff_number', e.target.value)} />
                        <InputError message={errors.staff_number} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="phone">Phone</Label>
                        <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        <InputError message={errors.phone} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="job_title">Job title</Label>
                        <Input id="job_title" value={data.job_title} onChange={(e) => setData('job_title', e.target.value)} />
                        <InputError message={errors.job_title} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="department">Department</Label>
                        <Input id="department" value={data.department} onChange={(e) => setData('department', e.target.value)} />
                        <InputError message={errors.department} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="employment_type">Employment type</Label>
                        <Select value={data.employment_type} onValueChange={(v) => setData('employment_type', v)}>
                            <SelectTrigger id="employment_type">
                                <SelectValue placeholder="Select type" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="full_time">Full time</SelectItem>
                                <SelectItem value="part_time">Part time</SelectItem>
                                <SelectItem value="contract">Contract</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.employment_type} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="date_joined">Date joined</Label>
                        <Input id="date_joined" type="date" value={data.date_joined} onChange={(e) => setData('date_joined', e.target.value)} />
                        <InputError message={errors.date_joined} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="emergency_contact_name">Emergency contact name</Label>
                        <Input
                            id="emergency_contact_name"
                            value={data.emergency_contact_name}
                            onChange={(e) => setData('emergency_contact_name', e.target.value)}
                        />
                        <InputError message={errors.emergency_contact_name} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="emergency_contact_phone">Emergency contact phone</Label>
                        <Input
                            id="emergency_contact_phone"
                            type="tel"
                            value={data.emergency_contact_phone}
                            onChange={(e) => setData('emergency_contact_phone', e.target.value)}
                        />
                        <InputError message={errors.emergency_contact_phone} />
                    </div>

                    <div className="flex gap-2 pt-2">
                        <Button type="submit" disabled={processing}>
                            Save changes
                        </Button>
                        <Button type="button" variant="outline" onClick={() => history.back()}>
                            Cancel
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
