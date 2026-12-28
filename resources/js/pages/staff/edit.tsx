import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { type BreadcrumbItem, type StaffMember } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    staff: StaffMember;
    canChangeEmail: boolean;
}

const EMPLOYMENT_TYPES = [
    { value: 'full_time', label: 'Full time' },
    { value: 'part_time', label: 'Part time' },
    { value: 'contract', label: 'Contract' },
];

const LABELS: Record<string, string> = {
    name: 'Full name',
    email: 'Email address',
    staff_number: 'Staff number',
    phone: 'Phone',
    job_title: 'Job title',
    department: 'Department',
    employment_type: 'Employment type',
    date_joined: 'Date joined',
    emergency_contact_name: 'Emergency contact name',
    emergency_contact_phone: 'Emergency contact phone',
};

const PHONE_HELP = 'Include the country code, e.g. +255 712 345 678.';

export default function StaffEdit({ staff, canChangeEmail }: Props) {
    const p = staff.staff_profile;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Staff', href: '/staff' },
        { title: staff.name, href: `/staff/${staff.id}` },
        { title: 'Edit', href: `/staff/${staff.id}/edit` },
    ];

    const form = useForm({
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
    const { data, setData, errors } = form;

    return (
        <FormPage
            layout="sections"
            title={`Edit ${staff.name}`}
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`/staff/${staff.id}`);
            }}
        >
            <FormSection title="Account">
                <TextField id="name" label="Full name" required value={data.name} onChange={(v) => setData('name', v)} error={errors.name} />
                {canChangeEmail ? (
                    <TextField
                        id="email"
                        label="Email address"
                        type="email"
                        required
                        value={data.email}
                        onChange={(v) => setData('email', v)}
                        error={errors.email}
                    />
                ) : (
                    <FormField id="email_display" label="Email address">
                        <p className="text-muted-foreground text-sm">{staff.email}</p>
                    </FormField>
                )}
            </FormSection>

            <FormSection title="Work details">
                <TextField
                    id="staff_number"
                    label="Staff number"
                    value={data.staff_number}
                    onChange={(v) => setData('staff_number', v)}
                    error={errors.staff_number}
                />
                <TextField
                    id="job_title"
                    label="Job title"
                    value={data.job_title}
                    onChange={(v) => setData('job_title', v)}
                    error={errors.job_title}
                />
                <TextField
                    id="department"
                    label="Department"
                    value={data.department}
                    onChange={(v) => setData('department', v)}
                    error={errors.department}
                />
                <SelectField
                    id="employment_type"
                    label="Employment type"
                    placeholder="Select a type"
                    value={data.employment_type}
                    onChange={(v) => setData('employment_type', v)}
                    options={EMPLOYMENT_TYPES}
                    error={errors.employment_type}
                />
                <TextField
                    id="date_joined"
                    label="Date joined"
                    type="date"
                    value={data.date_joined}
                    onChange={(v) => setData('date_joined', v)}
                    error={errors.date_joined}
                />
            </FormSection>

            <FormSection title="Contact">
                <TextField
                    id="phone"
                    label="Phone"
                    type="tel"
                    helper={PHONE_HELP}
                    value={data.phone}
                    onChange={(v) => setData('phone', v)}
                    error={errors.phone}
                />
            </FormSection>

            <FormSection title="Emergency contact">
                <TextField
                    id="emergency_contact_name"
                    label="Name"
                    value={data.emergency_contact_name}
                    onChange={(v) => setData('emergency_contact_name', v)}
                    error={errors.emergency_contact_name}
                />
                <TextField
                    id="emergency_contact_phone"
                    label="Phone"
                    type="tel"
                    helper={PHONE_HELP}
                    value={data.emergency_contact_phone}
                    onChange={(v) => setData('emergency_contact_phone', v)}
                    error={errors.emergency_contact_phone}
                />
            </FormSection>

            <FormActions sticky processing={form.processing} submitLabel="Save changes" processingLabel="Saving…" cancelHref={`/staff/${staff.id}`} />
        </FormPage>
    );
}
