import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { TextField } from '@/components/form/text-field';
import { IconTile } from '@/components/icon-tile';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Image as ImageIcon, School } from 'lucide-react';

interface Profile {
    name: string;
    motto: string;
    phone: string;
    email: string;
    address: string;
    website: string;
}

interface Props {
    profile: Profile;
    canManage: boolean;
    canOpenBranding: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'School Setup', href: '/school-setup' },
    { title: 'School profile', href: '/school-setup/profile' },
];

const ROWS: { key: keyof Profile; label: string }[] = [
    { key: 'name', label: 'School name' },
    { key: 'motto', label: 'Motto' },
    { key: 'phone', label: 'Phone' },
    { key: 'email', label: 'Email' },
    { key: 'address', label: 'Address' },
    { key: 'website', label: 'Website' },
];

const FIELD_LABELS: Record<string, string> = Object.fromEntries(ROWS.map((r) => [r.key, r.label]));

function BrandingCard({ canOpen }: { canOpen: boolean }) {
    return (
        <Card>
            <CardHeader className="flex-row items-start gap-4">
                <IconTile icon={ImageIcon} />
                <div className="min-w-0 flex-1 space-y-1">
                    <CardTitle>Logos, stamp and signatures</CardTitle>
                    <CardDescription>These are kept with the report card branding, where the head names are also set.</CardDescription>
                </div>
                {canOpen && (
                    <Button asChild variant="outline" className="max-md:h-11">
                        <Link href="/reports/branding">Open report card branding</Link>
                    </Button>
                )}
            </CardHeader>
        </Card>
    );
}

export default function SchoolProfile({ profile, canManage, canOpenBranding }: Props) {
    const form = useForm<Profile>({ ...profile });
    const { data, setData, errors } = form;

    if (!canManage) {
        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <Head title="School profile" />
                <div className="space-y-6 px-4 py-6 sm:px-6">
                    <PageHeader
                        title="School profile"
                        description="The school's name and contact details. Only people who manage report settings can change them."
                    />
                    <Card>
                        <CardHeader className="flex-row items-center gap-4">
                            <IconTile icon={School} />
                            <CardTitle>{profile.name || 'School'}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="divide-y">
                                {ROWS.map((r) => (
                                    <div key={r.key} className="grid gap-1 py-3 sm:grid-cols-[12rem_1fr] sm:gap-6">
                                        <dt className="text-muted-foreground text-sm">{r.label}</dt>
                                        <dd className="text-sm break-words">{profile[r.key] || '—'}</dd>
                                    </div>
                                ))}
                            </dl>
                        </CardContent>
                    </Card>
                    <BrandingCard canOpen={canOpenBranding} />
                </div>
            </AppLayout>
        );
    }

    return (
        <FormPage
            title="School profile"
            description="The school's name and contact details. The name and motto are the ones printed on report cards."
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={FIELD_LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            layout="sections"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('school-setup.profile.update'));
            }}
            after={<BrandingCard canOpen={canOpenBranding} />}
        >
            <FormSection title="School" description="Printed on report cards.">
                <TextField
                    id="name"
                    label="School name"
                    required
                    maxLength={120}
                    value={data.name}
                    onChange={(v) => setData('name', v)}
                    error={errors.name}
                />
                <TextField
                    id="motto"
                    label="Motto"
                    required
                    maxLength={120}
                    value={data.motto}
                    onChange={(v) => setData('motto', v)}
                    error={errors.motto}
                />
            </FormSection>
            <FormSection title="Contact" description="How parents and visitors reach the school. All optional.">
                <TextField
                    id="phone"
                    label="Phone"
                    type="tel"
                    inputMode="tel"
                    maxLength={40}
                    helper="Include the country code, for example +255 700 000 000."
                    value={data.phone}
                    onChange={(v) => setData('phone', v)}
                    error={errors.phone}
                />
                <TextField
                    id="email"
                    label="Email"
                    type="email"
                    inputMode="email"
                    maxLength={120}
                    value={data.email}
                    onChange={(v) => setData('email', v)}
                    error={errors.email}
                />
                <TextField
                    id="address"
                    label="Address"
                    maxLength={255}
                    value={data.address}
                    onChange={(v) => setData('address', v)}
                    error={errors.address}
                />
                <TextField
                    id="website"
                    label="Website"
                    type="url"
                    maxLength={150}
                    placeholder="https://"
                    helper="Start with https:// or http://."
                    value={data.website}
                    onChange={(v) => setData('website', v)}
                    error={errors.website}
                />
            </FormSection>
            <FormActions processing={form.processing} submitLabel="Save profile" processingLabel="Saving…" cancelHref={route('school-setup.index')} />
        </FormPage>
    );
}
