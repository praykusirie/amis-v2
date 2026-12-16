import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { roleLabel } from '@/lib/roles';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    staffId: number;
    heldRoles: string[];
    assignableRoles: string[];
    version: string;
}

export default function UserRolesPanel({ staffId, heldRoles, assignableRoles, version }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [role, setRole] = useState('');
    const [reason, setReason] = useState('');

    const options = { preserveScroll: true, onSuccess: () => (setReason(''), setRole('')) };
    const removable = heldRoles.filter((name) => assignableRoles.includes(name));
    const addable = assignableRoles.filter((name) => !heldRoles.includes(name));

    function remove(name: string) {
        router.delete(`/staff/${staffId}/roles/${name}`, { ...options, data: { reason, version } });
    }

    return (
        <section className="mt-8 space-y-3">
            <h2 className="text-sm font-medium">Change roles</h2>
            <ReasonField id="role-reason" value={reason} onChange={setReason} error={errors.reason} hint="Required, at least 10 characters." />

            {removable.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    {removable.map((name) => (
                        <Button key={name} variant="outline" className="text-destructive min-h-11" onClick={() => remove(name)}>
                            Remove {roleLabel(name)}
                        </Button>
                    ))}
                </div>
            )}

            {addable.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    <Select value={role} onValueChange={setRole}>
                        <SelectTrigger className="min-h-11 w-64" aria-label="Role to assign">
                            <SelectValue placeholder="Choose a role" />
                        </SelectTrigger>
                        <SelectContent>
                            {addable.map((name) => (
                                <SelectItem key={name} value={name}>
                                    {roleLabel(name)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button
                        className="min-h-11"
                        disabled={!role}
                        onClick={() => router.post(`/staff/${staffId}/roles`, { role, reason, version }, options)}
                    >
                        Assign role
                    </Button>
                </div>
            )}

            <InputError message={errors.role ?? errors.version} />
        </section>
    );
}
