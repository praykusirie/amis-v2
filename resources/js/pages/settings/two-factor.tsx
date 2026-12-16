import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import { TextField } from '@/components/form/text-field';
import HeadingSmall from '@/components/heading-small';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { ShieldCheck } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Two-factor authentication',
        href: '/settings/two-factor',
    },
];

interface TwoFactorProps {
    enabled: boolean;
    confirmed: boolean;
    hasSecret: boolean;
}

export default function TwoFactor({ enabled, confirmed, hasSecret }: TwoFactorProps) {
    const confirmForm = useForm({ code: '' });

    const enable: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(route('two-factor.enable'));
    };

    const submitConfirm: FormEventHandler = (e) => {
        e.preventDefault();
        confirmForm.post(route('two-factor.confirm'), {
            onFinish: () => confirmForm.reset('code'),
        });
    };

    const disable: FormEventHandler = (e) => {
        e.preventDefault();
        router.delete(route('two-factor.disable'));
    };

    const regenerate: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(route('two-factor.recovery-codes.regenerate'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Two-factor authentication" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Two-factor authentication" description="Add extra security to your account using an authenticator app." />

                    {!hasSecret && (
                        <form onSubmit={enable}>
                            <Button type="submit" className="max-md:h-11">
                                Enable two-factor authentication
                            </Button>
                        </form>
                    )}

                    {hasSecret && !confirmed && (
                        <div className="space-y-4">
                            <p className="text-muted-foreground text-sm">
                                Scan the QR code below with your authenticator app, then enter the code to confirm.
                            </p>

                            <img src={route('two-factor.qr-code')} alt="Two-factor authentication QR code" className="h-48 w-48 rounded border" />

                            <form onSubmit={submitConfirm} className="max-w-xs space-y-4">
                                <TextField
                                    id="code"
                                    label="Verification code"
                                    required
                                    helper="The 6-digit code from your authenticator app."
                                    value={confirmForm.data.code}
                                    onChange={(v) => confirmForm.setData('code', v)}
                                    error={confirmForm.errors.code}
                                    autoComplete="one-time-code"
                                    inputMode="numeric"
                                    placeholder="000000"
                                />
                                <Button type="submit" disabled={confirmForm.processing} className="max-md:h-11">
                                    {confirmForm.processing ? <InlineSpinner label="Confirming…" /> : 'Confirm'}
                                </Button>
                            </form>
                        </div>
                    )}

                    {enabled && (
                        <div className="space-y-4">
                            <p className="text-success flex items-center gap-2 text-sm font-medium">
                                <ShieldCheck className="size-4" aria-hidden />
                                Two-factor authentication is active.
                            </p>

                            <div className="flex flex-wrap gap-3">
                                <form onSubmit={regenerate}>
                                    <Button type="submit" variant="outline" className="max-md:h-11">
                                        Regenerate recovery codes
                                    </Button>
                                </form>

                                <form onSubmit={disable}>
                                    <Button type="submit" variant="destructive" className="max-md:h-11">
                                        Disable two-factor authentication
                                    </Button>
                                </form>
                            </div>
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
