import { ConfirmDialog } from '@/components/confirm-dialog';
import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PermissionCatalog, type RoleColumn } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Fragment, useEffect, useRef, useState } from 'react';

type Leaving = { kind: 'role'; name: string } | { kind: 'visit'; url: string; replace: boolean } | null;

interface Props {
    roles: RoleColumn[];
    catalog: PermissionCatalog;
    pinnedPermissions: string[];
    adminFloorPermissions: string[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Role Permissions', href: '/role-permissions' }];
const readable = (name: string) => name.replace(/_/g, ' ');

export default function RolePermissions({ roles, catalog, pinnedPermissions, adminFloorPermissions }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [selected, setSelected] = useState(roles.find((r) => r.editable)?.name ?? '');
    const role = roles.find((r) => r.name === selected);
    const [draft, setDraft] = useState<string[]>(role?.permissions ?? []);
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [leaving, setLeaving] = useState<Leaving>(null);
    // Set while we re-issue a navigation the user has just confirmed, so the guard lets it through.
    const allowLeave = useRef(false);

    // Reload the draft only when the role or its saved version changes, so a failed save keeps it.
    const draftKey = `${role?.name}:${role?.version}`;
    const [loadedKey, setLoadedKey] = useState(draftKey);

    if (draftKey !== loadedKey) {
        setLoadedKey(draftKey);
        setDraft(role?.permissions ?? []);
    }

    const added = draft.filter((p) => !role?.permissions.includes(p));
    const removed = (role?.permissions ?? []).filter((p) => !draft.includes(p));
    const dirty = added.length + removed.length > 0;

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const beforeUnload = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', beforeUnload);
        // Saving (non-GET) passes; leaving the page (GET) is held until the user confirms in the dialog.
        const stop = router.on('before', (e) => {
            const { method, url, replace } = e.detail.visit;
            if (method !== 'get' || allowLeave.current) {
                return;
            }
            setLeaving({ kind: 'visit', url: url.href, replace });

            return false;
        });

        return () => {
            window.removeEventListener('beforeunload', beforeUnload);
            stop();
        };
    }, [dirty]);

    function pick(name: string) {
        if (dirty) {
            setLeaving({ kind: 'role', name });
        } else {
            setSelected(name);
            setReason('');
        }
    }

    function discardAndContinue() {
        if (leaving?.kind === 'role') {
            setSelected(leaving.name);
            setReason('');
        } else if (leaving?.kind === 'visit') {
            allowLeave.current = true;
            router.visit(leaving.url, { replace: leaving.replace, onFinish: () => (allowLeave.current = false) });
        }
    }

    function locked(permission: string): boolean {
        const held = role?.permissions.includes(permission) ?? false;

        return (
            !role?.editable ||
            pinnedPermissions.includes(permission) ||
            (!held && (role.name === 'parent' || (role.name !== 'admin' && adminFloorPermissions.includes(permission))))
        );
    }

    function save() {
        router.patch(
            `/role-permissions/${selected}`,
            { permissions: draft, reason, version: role?.version ?? '' },
            { preserveScroll: true, preserveState: true, onSuccess: () => setReason('') },
        );
    }

    const term = search.trim().toLowerCase();
    // Small screens show only the role being edited.
    const columnClass = (name: string) => (name === selected ? 'bg-muted/50 p-2' : 'hidden p-2 lg:table-cell');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Role Permissions" />

            <div className="space-y-4 px-4 py-6 sm:px-6">
                <h1 className="text-xl font-semibold">Role Permissions</h1>

                <div className="flex flex-col gap-2 sm:flex-row">
                    <Select value={selected} onValueChange={pick}>
                        <SelectTrigger className="min-h-11 w-64" aria-label="Role to edit">
                            <SelectValue placeholder="Role to edit" />
                        </SelectTrigger>
                        <SelectContent>
                            {roles
                                .filter((r) => r.editable)
                                .map((r) => (
                                    <SelectItem key={r.name} value={r.name}>
                                        {readable(r.name)}
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                    <Input
                        aria-label="Search permissions"
                        placeholder="Search permissions…"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="min-h-11 sm:w-64"
                    />
                </div>

                <div className="overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left">
                                <th className="bg-background sticky left-0 p-2">Permission</th>
                                {roles.map((r) => (
                                    <th key={r.name} className={columnClass(r.name)}>
                                        {readable(r.name)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(catalog).map(([module, permissions]) => {
                                const rows = Object.entries(permissions).filter(([key, label]) => `${key} ${label}`.toLowerCase().includes(term));

                                return rows.length === 0 ? null : (
                                    <Fragment key={module}>
                                        <tr className="border-b">
                                            <th colSpan={roles.length + 1} className="text-muted-foreground p-2 text-left text-xs uppercase">
                                                {module}
                                            </th>
                                        </tr>
                                        {rows.map(([key, label]) => (
                                            <tr key={key} className="border-b">
                                                <th scope="row" className="bg-background sticky left-0 p-2 text-left font-normal">
                                                    {label}
                                                </th>
                                                {roles.map((r) => (
                                                    <td key={r.name} className={columnClass(r.name)}>
                                                        <Checkbox
                                                            aria-label={`${label} for ${readable(r.name)}`}
                                                            checked={
                                                                r.name === 'super_admin' ||
                                                                (r.name === selected ? draft : r.permissions).includes(key)
                                                            }
                                                            disabled={r.name !== selected || locked(key)}
                                                            onCheckedChange={(on) => setDraft(on ? [...draft, key] : draft.filter((p) => p !== key))}
                                                        />
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                <InputError message={errors.permissions ?? errors.version} />

                {dirty && (
                    <section className="space-y-3 rounded-md border p-4">
                        <h2 className="text-sm font-medium">Changes to {readable(selected)}</h2>
                        {added.length > 0 && <p className="text-sm">Adding: {added.join(', ')}</p>}
                        {removed.length > 0 && <p className="text-destructive text-sm">Removing: {removed.join(', ')}</p>}
                        <ReasonField
                            id="toggle-reason"
                            value={reason}
                            onChange={setReason}
                            error={errors.reason}
                            hint="Required, at least 10 characters."
                        />
                        <div className="flex gap-2">
                            <Button className="min-h-11" onClick={save}>
                                Save changes
                            </Button>
                            <Button variant="outline" className="min-h-11" onClick={() => setDraft(role?.permissions ?? [])}>
                                Discard
                            </Button>
                        </div>
                    </section>
                )}
            </div>

            <ConfirmDialog
                open={!!leaving}
                onOpenChange={(o) => !o && setLeaving(null)}
                title="Discard unsaved permission changes?"
                description={`You have ${added.length + removed.length} unsaved change${added.length + removed.length === 1 ? '' : 's'} to ${readable(selected)}. Leaving now will lose them.`}
                confirmLabel="Discard changes"
                cancelLabel="Keep editing"
                destructive
                onConfirm={discardAndContinue}
            />
        </AppLayout>
    );
}
