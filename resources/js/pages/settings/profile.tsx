import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useRef, useState } from 'react';

import { FormField } from '@/components/form/form-field';
import { TextField } from '@/components/form/text-field';
import { useFocusFirstError } from '@/components/form/use-focus-first-error';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import HeadingSmall from '@/components/heading-small';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { CircleCheck } from 'lucide-react';

interface StaffProfile {
    phone: string | null;
    photo_path: string | null;
}

interface Props {
    status?: string;
    isStaff: boolean;
    staffProfile: StaffProfile | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: '/settings/profile',
    },
];

export default function Profile({ isStaff, staffProfile, status }: Props) {
    const { auth } = usePage<SharedData>().props;
    const photoInput = useRef<HTMLInputElement>(null);
    const [photoProcessing, setPhotoProcessing] = useState(false);
    const [photoError, setPhotoError] = useState<string | null>(null);

    const { data, setData, patch, errors, processing, recentlySuccessful, isDirty } = useForm({
        name: auth.user.name,
        phone: staffProfile?.phone ?? '',
    });

    const { dialog } = useUnsavedChanges(isDirty, processing);
    useFocusFirstError(errors);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('profile.update'));
    };

    const uploadPhoto: FormEventHandler = (e) => {
        e.preventDefault();
        const file = photoInput.current?.files?.[0];
        if (!file) return;

        setPhotoError(null);
        const formData = new FormData();
        formData.append('photo', file);

        router.post(route('profile.photo.update'), formData, {
            onStart: () => setPhotoProcessing(true),
            onFinish: () => setPhotoProcessing(false),
            onError: (errs) => setPhotoError(errs.photo ?? null),
        });
    };

    const deletePhoto = () => {
        router.delete(route('profile.photo.destroy'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profile settings" />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall title="Profile information" description="Update your name and contact details" />

                    <form onSubmit={submit} className="space-y-6">
                        <TextField
                            id="name"
                            label="Name"
                            required
                            value={data.name}
                            onChange={(v) => setData('name', v)}
                            error={errors.name}
                            autoComplete="name"
                            placeholder="Full name"
                        />

                        <FormField id="email" label="Email address" helper="Email can only be changed by an administrator.">
                            <Input
                                type="email"
                                value={auth.user.email ?? ''}
                                placeholder="No email on file"
                                readOnly
                                disabled
                                autoComplete="username"
                                className="max-md:h-11"
                            />
                        </FormField>

                        {isStaff && (
                            <TextField
                                id="phone"
                                label="Phone"
                                type="tel"
                                helper="Include the country code, e.g. +255 700 000 000."
                                value={data.phone}
                                onChange={(v) => setData('phone', v)}
                                error={errors.phone}
                                autoComplete="tel"
                            />
                        )}

                        <div className="flex items-center gap-4">
                            <Button disabled={processing} className="max-md:h-11">
                                {processing ? <InlineSpinner label="Saving…" /> : 'Save changes'}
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

                    {isStaff && (
                        <div className="space-y-4 border-t pt-6">
                            <HeadingSmall title="Profile photo" description="JPG, PNG or WebP · max 2 MB" />

                            {staffProfile?.photo_path && (
                                <div className="flex items-center gap-4">
                                    <img
                                        src={route('staff.photo', auth.user.id)}
                                        alt="Profile photo"
                                        className="h-20 w-20 rounded-full object-cover"
                                    />
                                    <Button variant="outline" type="button" onClick={deletePhoto} disabled={photoProcessing}>
                                        Remove photo
                                    </Button>
                                </div>
                            )}

                            <form onSubmit={uploadPhoto} className="flex flex-wrap items-end gap-4">
                                <FormField id="photo" label="Choose a photo" error={photoError ?? undefined} className="max-w-xs">
                                    <Input ref={photoInput} type="file" accept="image/jpeg,image/png,image/webp" />
                                </FormField>
                                <Button type="submit" disabled={photoProcessing} className="max-md:h-11">
                                    Upload photo
                                </Button>
                            </form>
                        </div>
                    )}

                    {status && (
                        <p className="text-success flex items-center gap-2 text-sm">
                            <CircleCheck className="size-4" aria-hidden />
                            {status}
                        </p>
                    )}
                </div>
            </SettingsLayout>
            {dialog}
        </AppLayout>
    );
}
