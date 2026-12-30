import { Head, useForm } from '@inertiajs/react';
import { KeyRound, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface Props {
    token: string | null;
    valid: boolean;
}

interface ActivateForm {
    token: string;
    identifier: string;
    code: string;
    password: string;
    password_confirmation: string;
    [key: string]: string;
}

/** Where a parent opens their account: from the emailed link, or with the code the school office gave them. */
export default function Activate({ token, valid }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm<ActivateForm>({
        token: token ?? '',
        identifier: '',
        code: '',
        password: '',
        password_confirmation: '',
    });
    const byLink = token !== null;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/portal/activate', { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout
            title="Open your parent account"
            description={
                byLink ? 'Choose a password to finish.' : 'Enter the email or phone number the school holds and the code the school office gave you.'
            }
        >
            <Head title="Open your parent account" />

            {!valid ? (
                <div role="alert" className="border-border bg-muted rounded-xl border p-4 text-sm">
                    This link is not valid any more. Ask the school office for a new one.
                </div>
            ) : (
                <form className="flex flex-col gap-6" onSubmit={submit}>
                    {!byLink && (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="identifier">Email or phone number</Label>
                                <Input
                                    id="identifier"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    value={data.identifier}
                                    onChange={(e) => setData('identifier', e.target.value)}
                                />
                                <InputError message={errors.identifier} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="code">Activation code</Label>
                                <Input
                                    id="code"
                                    type="text"
                                    required
                                    autoComplete="one-time-code"
                                    autoCapitalize="characters"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                />
                                <InputError message={errors.code} />
                            </div>
                        </>
                    )}
                    {byLink && errors.code && <InputError message={errors.code} />}

                    <div className="grid gap-2">
                        <Label htmlFor="password">New password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            autoFocus={byLink}
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                        />
                        <p className="text-muted-foreground text-xs">At least 8 characters with upper and lower case letters and a number.</p>
                        <InputError message={errors.password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Repeat the password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                        />
                    </div>

                    <Button type="submit" className="w-full" disabled={processing}>
                        {processing ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <KeyRound className="h-4 w-4" />}
                        {processing ? 'Opening…' : 'Open my account'}
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}
