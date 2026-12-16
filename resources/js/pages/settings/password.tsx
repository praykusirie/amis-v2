import { TextField } from '@/components/form/text-field';
import { InlineSpinner } from '@/components/inline-spinner';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Password settings',
        href: '/settings/password',
    },
];

export default function Password() {
    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (errors) => {
                if (errors.password) {
                    reset('password', 'password_confirmation');
                    document.getElementById('password')?.focus();
                }

                if (errors.current_password) {
                    reset('current_password');
                    document.getElementById('current_password')?.focus();
                }
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profile settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Update password" description="Ensure your account is using a long, random password to stay secure" />

                    <form onSubmit={updatePassword} className="space-y-6">
                        <TextField
                            id="current_password"
                            label="Current password"
                            type="password"
                            required
                            value={data.current_password}
                            onChange={(v) => setData('current_password', v)}
                            error={errors.current_password}
                            autoComplete="current-password"
                        />
                        <TextField
                            id="password"
                            label="New password"
                            type="password"
                            required
                            value={data.password}
                            onChange={(v) => setData('password', v)}
                            error={errors.password}
                            autoComplete="new-password"
                        />
                        <TextField
                            id="password_confirmation"
                            label="Confirm new password"
                            type="password"
                            required
                            value={data.password_confirmation}
                            onChange={(v) => setData('password_confirmation', v)}
                            error={errors.password_confirmation}
                            autoComplete="new-password"
                        />

                        <div className="flex items-center gap-4">
                            <Button disabled={processing} className="max-md:h-11">
                                {processing ? <InlineSpinner label="Saving…" /> : 'Save password'}
                            </Button>

                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-muted-foreground text-sm">Saved</p>
                            </Transition>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
