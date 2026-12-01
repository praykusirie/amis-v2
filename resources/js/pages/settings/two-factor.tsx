import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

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
                            <Button type="submit">Enable two-factor authentication</Button>
                        </form>
                    )}

                    {hasSecret && !confirmed && (
                        <div className="space-y-4">
                            <p className="text-muted-foreground text-sm">
                                Scan the QR code below with your authenticator app, then enter the code to confirm.
                            </p>

                            <img src={route('two-factor.qr-code')} alt="Two-factor authentication QR code" className="h-48 w-48 rounded border" />

                            <form onSubmit={submitConfirm} className="max-w-xs space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="code">Verification code</Label>
                                    <Input
                                        id="code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        value={confirmForm.data.code}
                                        onChange={(e) => confirmForm.setData('code', e.target.value)}
                                        placeholder="000000"
                                    />
                                    <InputError message={confirmForm.errors.code} />
                                </div>
                                <Button type="submit" disabled={confirmForm.processing}>
                                    Confirm
                                </Button>
                            </form>
                        </div>
                    )}

                    {enabled && (
                        <div className="space-y-4">
                            <p className="text-sm font-medium text-green-600">Two-factor authentication is active.</p>

                            <div className="flex gap-3">
                                <form onSubmit={regenerate}>
                                    <Button type="submit" variant="outline">
                                        Regenerate recovery codes
                                    </Button>
                                </form>

                                <form onSubmit={disable}>
                                    <Button type="submit" variant="destructive">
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
