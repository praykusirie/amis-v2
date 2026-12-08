import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Guardian } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    guardian: Guardian;
}

export default function GuardianEdit({ guardian }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Guardian', href: `/guardians/${guardian.id}/edit` },
        { title: 'Edit', href: `/guardians/${guardian.id}/edit` },
    ];

    const { data, setData, patch, processing, errors } = useForm({
        full_name: guardian.full_name,
        phone: guardian.phone ?? '',
        whatsapp: guardian.whatsapp ?? '',
        email: guardian.email ?? '',
        preferred_channel: guardian.preferred_channel,
        receive_reports: guardian.receive_reports,
        address: guardian.address ?? '',
        occupation: guardian.occupation ?? '',
        notes: guardian.notes ?? '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        patch(`/guardians/${guardian.id}`);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${guardian.full_name}`} />

            <div className="px-4 py-6 sm:px-6">
                <h1 className="mb-6 text-xl font-semibold">Edit {guardian.full_name}</h1>

                <form onSubmit={submit} className="max-w-lg space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="full_name">Full name</Label>
                        <Input id="full_name" value={data.full_name} onChange={(e) => setData('full_name', e.target.value)} required />
                        <InputError message={errors.full_name} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="phone">Phone</Label>
                        <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        <InputError message={errors.phone} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="whatsapp">WhatsApp number</Label>
                        <Input id="whatsapp" value={data.whatsapp} onChange={(e) => setData('whatsapp', e.target.value)} />
                        <InputError message={errors.whatsapp} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="email">Email</Label>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="preferred_channel">Preferred contact channel</Label>
                        <Select
                            value={data.preferred_channel}
                            onValueChange={(v) => setData('preferred_channel', v as Guardian['preferred_channel'])}
                        >
                            <SelectTrigger id="preferred_channel">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="sms">SMS</SelectItem>
                                <SelectItem value="whatsapp">WhatsApp</SelectItem>
                                <SelectItem value="email">Email</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.preferred_channel} />
                    </div>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="receive_reports"
                            checked={data.receive_reports}
                            onCheckedChange={(checked: boolean | 'indeterminate') => setData('receive_reports', checked === true)}
                        />
                        <Label htmlFor="receive_reports">Receive reports</Label>
                        <InputError message={errors.receive_reports} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="occupation">Occupation</Label>
                        <Input id="occupation" value={data.occupation} onChange={(e) => setData('occupation', e.target.value)} />
                        <InputError message={errors.occupation} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="address">Address</Label>
                        <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        <InputError message={errors.address} />
                    </div>

                    <div className="space-y-1">
                        <Label htmlFor="notes">Notes</Label>
                        <Textarea
                            id="notes"
                            value={data.notes}
                            onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => setData('notes', e.target.value)}
                            rows={3}
                        />
                        <InputError message={errors.notes} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        Save changes
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
