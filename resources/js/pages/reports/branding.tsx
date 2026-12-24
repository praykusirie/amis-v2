import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { InlineSpinner } from '@/components/inline-spinner';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type BrandingProps, type BrandingSlot } from '@/types/report-branding';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Report card branding', href: '/reports/branding' }];

const KIND_LABELS: Record<string, string> = {
    logo: 'School logo (left of the header)',
    report_logo: 'Report logo (right of the header)',
    stamp: 'School stamp',
    primary_head_signature: 'Primary Head signature',
    secondary_head_signature: 'Head of Secondary signature',
    signature: 'My signature (printed as homeroom teacher)',
};

function ImageSlot({ kind, slot, label }: { kind: string; slot: BrandingSlot | null; label: string }) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const inputId = `file-${kind}`;

    function upload(file: File | undefined) {
        if (!file) return;
        setBusy(true);
        setError(null);
        router.post(
            '/reports/branding/assets',
            { kind, file },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => setError(errors.file ?? errors.kind ?? 'The image was not saved.'),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <li className="flex flex-col gap-3 py-4 md:flex-row md:items-center md:gap-4">
            <div className="md:w-64">
                <p className="font-medium">{label}</p>
                <p className="text-muted-foreground text-xs">PNG or JPEG, up to 1 MB.</p>
            </div>
            <div className="flex h-20 w-40 items-center justify-center rounded-md border bg-white">
                {slot ? (
                    <img
                        src={`/reports/branding/assets/${slot.id}?v=${slot.updated_at ?? ''}`}
                        alt={label}
                        className="max-h-full max-w-full object-contain"
                    />
                ) : (
                    <span className="text-muted-foreground text-xs">Nothing uploaded</span>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <label htmlFor={inputId} className="sr-only">
                    Choose an image for {label}
                </label>
                <Input
                    id={inputId}
                    type="file"
                    accept="image/png,image/jpeg"
                    disabled={busy}
                    className="max-w-64 max-md:h-11"
                    onChange={(e) => upload(e.target.files?.[0])}
                />
                {busy && <InlineSpinner label="Uploading" />}
                {slot && (
                    <Button variant="ghost" size="sm" className="max-md:h-11" onClick={() => setConfirmOpen(true)} disabled={busy}>
                        Remove
                    </Button>
                )}
            </div>
            {error && (
                <p role="alert" className="text-destructive text-sm md:basis-full">
                    {error}
                </p>
            )}
            {slot && (
                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={`Remove ${label}?`}
                    description="New report card versions will print this place blank. Cards already made are not changed."
                    confirmLabel="Remove image"
                    cancelLabel="Keep image"
                    destructive
                    onConfirm={() => router.delete(`/reports/branding/assets/${slot.id}`, { preserveScroll: true })}
                />
            )}
        </li>
    );
}

export default function Branding({ can_manage, settings, setting_labels, slots, own_signature, templates }: BrandingProps) {
    const form = useForm<{ settings: Record<string, string> }>({ settings: settings ?? {} });

    function save(e: React.FormEvent) {
        e.preventDefault();
        form.put('/reports/branding/settings', { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Report card branding" />
            <div className="space-y-4 px-4 py-6 sm:px-6">
                <PageHeader
                    title="Report card branding"
                    description="The names, logos and signatures printed on report cards. A change makes older cards out of date: they are made again as a new version."
                />
                {can_manage && settings && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Names and motto</CardTitle>
                            <CardDescription>Printed on every card of the matching section.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={save} className="grid max-w-xl gap-4">
                                {Object.keys(settings).map((key) => (
                                    <FormField
                                        key={key}
                                        id={key}
                                        label={setting_labels[key] ?? key}
                                        required
                                        error={form.errors[`settings.${key}` as 'settings']}
                                    >
                                        <Input
                                            value={form.data.settings[key] ?? ''}
                                            maxLength={120}
                                            onChange={(e) => form.setData('settings', { ...form.data.settings, [key]: e.target.value })}
                                        />
                                    </FormField>
                                ))}
                                <div>
                                    <Button type="submit" disabled={form.processing} className="max-md:h-11">
                                        {form.processing ? <InlineSpinner label="Saving" /> : 'Save names and motto'}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}
                {can_manage && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Logos, stamp and head signatures</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y" aria-label="Report card images">
                                {Object.entries(slots).map(([kind, slot]) => (
                                    <ImageSlot key={kind} kind={kind} slot={slot} label={KIND_LABELS[kind] ?? kind} />
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}
                <Card>
                    <CardHeader>
                        <CardTitle>My signature</CardTitle>
                        <CardDescription>Printed under your name on the cards of the class you are homeroom teacher of.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul aria-label="My signature">
                            <ImageSlot kind="signature" slot={own_signature} label={KIND_LABELS.signature} />
                        </ul>
                    </CardContent>
                </Card>
                {can_manage &&
                    (templates.length === 0 ? (
                        <EmptyState title="No layouts yet" description="Run the reporting seeder to create the five card layouts." />
                    ) : (
                        <Card>
                            <CardHeader>
                                <CardTitle>Card layouts</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul className="divide-y" aria-label="Card layouts">
                                    {templates.map((t) => (
                                        <li key={t.key} className="flex justify-between py-2 text-sm">
                                            <span>{t.name}</span>
                                            <span className="text-muted-foreground">version {t.version}</span>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    ))}
            </div>
        </AppLayout>
    );
}
