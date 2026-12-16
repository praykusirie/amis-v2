import { ConfirmDialog } from '@/components/confirm-dialog';
import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type PermissionCatalog, type PermissionSource } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    staffId: number;
    catalog: PermissionCatalog;
    sources: Record<string, PermissionSource>;
    sensitive: string[];
    version: string;
}

const SOURCE_LABELS: Record<PermissionSource, string> = {
    role_default: 'Role default',
    extra_grant: 'Extra grant',
    revoked: 'Revoked',
    none: 'Not held',
};

export default function UserPermissionsPanel({ staffId, catalog, sources, sensitive, version }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [resetting, setResetting] = useState(false);

    function send(action: 'grant' | 'revoke' | 'reset', permission?: string) {
        router.post(
            `/staff/${staffId}/permissions/${action}`,
            { permission, reason: reason || null, version },
            { preserveScroll: true, onSuccess: () => setReason('') },
        );
    }

    const term = search.trim().toLowerCase();

    return (
        <section className="mt-8 space-y-3">
            <h2 className="text-sm font-medium">Permissions</h2>
            <ReasonField
                id="permission-reason"
                value={reason}
                onChange={setReason}
                error={errors.reason}
                hint="Required (at least 10 characters) to revoke, reset, or grant a sensitive permission."
            />
            <div className="flex flex-col gap-2 sm:flex-row">
                <Input
                    aria-label="Search permissions"
                    placeholder="Search permissions…"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    className="min-h-11 sm:w-64"
                />
                <Button variant="outline" className="min-h-11" onClick={() => setResetting(true)}>
                    Reset to role defaults
                </Button>
            </div>
            <InputError message={errors.permission ?? errors.version} />

            {Object.entries(catalog).map(([module, permissions]) => {
                const rows = Object.entries(permissions).filter(([key, label]) => `${key} ${label}`.toLowerCase().includes(term));

                return rows.length === 0 ? null : (
                    <div key={module}>
                        <h3 className="text-muted-foreground mt-4 mb-1 text-xs tracking-wide uppercase">{module}</h3>
                        <ul className="divide-y rounded-md border">
                            {rows.map(([key, label]) => {
                                const source = sources[key] ?? 'none';
                                const held = source === 'role_default' || source === 'extra_grant';

                                return (
                                    <li key={key} className="flex flex-wrap items-center gap-2 p-2 text-sm">
                                        <span className="flex-1">{label}</span>
                                        {sensitive.includes(key) && <Badge variant="outline">Sensitive</Badge>}
                                        <Badge variant={held ? 'default' : 'secondary'}>{SOURCE_LABELS[source]}</Badge>
                                        <Button
                                            variant="ghost"
                                            className="min-h-11 w-20"
                                            aria-label={`${held ? 'Revoke' : 'Grant'} ${label}`}
                                            onClick={() => send(held ? 'revoke' : 'grant', key)}
                                        >
                                            {held ? 'Revoke' : 'Grant'}
                                        </Button>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                );
            })}

            <ConfirmDialog
                open={resetting}
                onOpenChange={setResetting}
                title="Reset to role defaults?"
                description="Every extra grant and revoke for this person will be removed. They keep only what their roles give them."
                confirmLabel="Reset permissions"
                cancelLabel="Keep permissions"
                destructive
                onConfirm={() =>
                    new Promise<void>((resolve) =>
                        router.post(
                            `/staff/${staffId}/permissions/reset`,
                            { reason: reason || null, version },
                            { preserveScroll: true, onSuccess: () => setReason(''), onFinish: () => resolve() },
                        ),
                    )
                }
            />
        </section>
    );
}
