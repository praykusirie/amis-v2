import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useRef, useState } from 'react';

import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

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

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: auth.user.name,
        phone: staffProfile?.phone ?? '',
    });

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
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                className="mt-1 block w-full"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                required
                                autoComplete="name"
                                placeholder="Full name"
                            />
                            <InputError className="mt-2" message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>
                            <Input
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={auth.user.email}
                                readOnly
                                disabled
                                autoComplete="username"
                            />
                            <p className="text-sm text-neutral-500">Email can only be changed by an administrator.</p>
                        </div>

                        {isStaff && (
                            <div className="grid gap-2">
                                <Label htmlFor="phone">Phone</Label>
                                <Input
                                    id="phone"
                                    type="tel"
                                    className="mt-1 block w-full"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    autoComplete="tel"
                                    placeholder="+255 700 000 000"
                                />
                                <InputError className="mt-2" message={errors.phone} />
                            </div>
                        )}

                        <div className="flex items-center gap-4">
                            <Button disabled={processing}>Save</Button>
                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-sm text-neutral-600">Saved</p>
                            </Transition>
                        </div>
                    </form>

                    {isStaff && (
                        <div className="space-y-4 border-t pt-6">
                            <HeadingSmall title="Profile photo" description="JPG, PNG or WebP · max 2 MB" />

                            {staffProfile?.photo_path && (
                                <div className="flex items-center gap-4">
                                    <img
                                        src={route('staff.photo.show', auth.user.id)}
                                        alt="Profile photo"
                                        className="h-20 w-20 rounded-full object-cover"
                                    />
                                    <Button variant="outline" type="button" onClick={deletePhoto} disabled={photoProcessing}>
                                        Remove photo
                                    </Button>
                                </div>
                            )}

                            <form onSubmit={uploadPhoto} className="flex items-center gap-4">
                                <Input ref={photoInput} type="file" accept="image/jpeg,image/png,image/webp" className="max-w-xs" />
                                <Button type="submit" disabled={photoProcessing}>
                                    Upload photo
                                </Button>
                            </form>
                            {photoError && <p className="text-sm text-red-600">{photoError}</p>}
                        </div>
                    )}

                    {status && <p className="text-sm text-green-600">{status}</p>}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
