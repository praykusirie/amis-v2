import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    roles: string[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Staff', href: '/staff' },
    { title: 'Add Staff Member', href: '/staff/create' },
];

export default function StaffCreate({ roles }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        role: '',
        staff_number: '',
        phone: '',
        job_title: '',
        department: '',
        employment_type: '',
        date_joined: '',
        emergency_contact_name: '',
        emergency_contact_phone: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post('/staff');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Staff Member" />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Add Staff Member</h1>

                <form onSubmit={submit} className="max-w-lg space-y-4">
                    {/* Account details */}
                    <div className="space-y-1">
                        <Label htmlFor="name">Full name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="email">Email address</Label>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                        <InputError message={errors.email} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="role">Role</Label>
                        <Select value={data.role} onValueChange={(v) => setData('role', v)}>
                            <SelectTrigger id="role">
                                <SelectValue placeholder="Select a role" />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((r) => (
                                    <SelectItem key={r} value={r}>
                                        {r.replace(/_/g, ' ')}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.role} />
                    </div>

                    {/* Profile details */}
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
                            Create staff member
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
