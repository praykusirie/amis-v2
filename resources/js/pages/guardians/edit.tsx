import { CheckField } from '@/components/form/check-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { PortalAccessCard, type PortalAccess } from '@/components/portal/portal-access-card';
import { Textarea } from '@/components/ui/textarea';
import { type BreadcrumbItem, type Guardian } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    guardian: Guardian;
    portal: PortalAccess;
}

const CHANNELS = [
    { value: 'sms', label: 'SMS' },
    { value: 'whatsapp', label: 'WhatsApp' },
    { value: 'email', label: 'Email' },
];

const LABELS: Record<string, string> = {
    full_name: 'Full name',
    phone: 'Phone',
    whatsapp: 'WhatsApp number',
    email: 'Email',
    preferred_channel: 'Preferred contact channel',
    receive_reports: 'Receive reports',
    occupation: 'Occupation',
    address: 'Address',
    notes: 'Notes',
};

const PHONE_HELP = 'Include the country code, e.g. +255 712 345 678.';

export default function GuardianEdit({ guardian, portal }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Guardian', href: `/guardians/${guardian.id}/edit` },
        { title: 'Edit', href: `/guardians/${guardian.id}/edit` },
    ];

    const form = useForm({
        full_name: guardian.full_name,
        phone: guardian.phone ?? '',
        whatsapp: guardian.whatsapp ?? '',
        email: guardian.email ?? '',
        preferred_channel: guardian.preferred_channel as string,
        receive_reports: guardian.receive_reports,
        address: guardian.address ?? '',
        occupation: guardian.occupation ?? '',
        notes: guardian.notes ?? '',
    });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title={`Edit ${guardian.full_name}`}
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`/guardians/${guardian.id}`);
            }}
        >
            <FormSection title="Guardian">
                <TextField
                    id="full_name"
                    label="Full name"
                    required
                    value={data.full_name}
                    onChange={(v) => setData('full_name', v)}
                    error={errors.full_name}
                />
                <TextField
                    id="occupation"
                    label="Occupation"
                    value={data.occupation}
                    onChange={(v) => setData('occupation', v)}
                    error={errors.occupation}
                />
                <TextField id="address" label="Address" value={data.address} onChange={(v) => setData('address', v)} error={errors.address} />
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
                <TextField
                    id="whatsapp"
                    label="WhatsApp number"
                    type="tel"
                    helper={PHONE_HELP}
                    value={data.whatsapp}
                    onChange={(v) => setData('whatsapp', v)}
                    error={errors.whatsapp}
                />
                <TextField id="email" label="Email" type="email" value={data.email} onChange={(v) => setData('email', v)} error={errors.email} />
                <SelectField
                    id="preferred_channel"
                    label="Preferred contact channel"
                    required
                    placeholder="Select a channel"
                    value={data.preferred_channel}
                    onChange={(v) => setData('preferred_channel', v)}
                    options={CHANNELS}
                    error={errors.preferred_channel}
                />
                <CheckField
                    id="receive_reports"
                    label="Receive reports"
                    checked={data.receive_reports}
                    onChange={(c) => setData('receive_reports', c)}
                    error={errors.receive_reports}
                />
            </FormSection>

            <FormSection title="Parent portal access">
                <PortalAccessCard guardianId={guardian.id} portal={portal} error={(errors as Record<string, string | undefined>).portal} />
            </FormSection>

            <FormSection title="Notes">
                <FormField id="notes" label="Notes" error={errors.notes}>
                    <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={3} />
                </FormField>
            </FormSection>

            <FormActions sticky processing={form.processing} submitLabel="Save changes" processingLabel="Saving…" />
        </FormPage>
    );
}
