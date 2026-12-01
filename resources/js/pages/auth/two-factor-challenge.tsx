import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface TwoFactorForm {
    code: string;
    [key: string]: string;
}

export default function TwoFactorChallenge() {
    const { data, setData, post, processing, errors, reset } = useForm<TwoFactorForm>({
        code: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.login'), {
            onFinish: () => reset('code'),
        });
    };

    return (
        <AuthLayout title="Two-factor authentication" description="Enter your authenticator code or a recovery code to continue">
            <Head title="Two-factor authentication" />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="code">Authentication code</Label>
                        <Input
                            id="code"
                            type="text"
                            required
                            autoFocus
                            autoComplete="one-time-code"
                            inputMode="numeric"
                            tabIndex={1}
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                            placeholder="000000"
                        />
                        <InputError message={errors.code} />
                    </div>

                    <Button type="submit" className="w-full" tabIndex={2} disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Verify
                    </Button>
                </div>
            </form>
        </AuthLayout>
    );
}
