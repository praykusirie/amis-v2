import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { CopyFromRoleDialog } from '@/components/identity/copy-from-role-dialog';
import { LockNote, SensitiveNote } from '@/components/identity/lock-note';
import { PermissionGroup } from '@/components/identity/permission-group';
import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { copyFromRole, flattenCatalog, groupState, lockReason, matchesSearch, toggleGroup } from '@/lib/permissions';
import { clearDraft, draftKey, loadDraft, saveDraft } from '@/lib/role-draft';
import { flagBlockers, flagRefusal, holdersBlock, LEVEL_CHOICES } from '@/lib/role-levels';
import { roleLabel } from '@/lib/roles';
import { type Auth, type BreadcrumbItem, type CustomRole, type PermissionCatalog, type PermissionDescriptions, type RoleColumn } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { ChevronsDownUp, ChevronsUpDown, Copy, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

interface Props {
    mode: 'create' | 'edit';
    role: CustomRole | null;
    startFrom: string | null;
    roles: RoleColumn[];
    catalog: PermissionCatalog;
    descriptions: PermissionDescriptions;
    sensitivePermissions: string[];
    superAdminOnlyPermissions: string[];
    viewerIsSuperAdmin: boolean;
    viewerIsAdmin: boolean;
    pinnedPermissions: string[];
    adminFloorPermissions: string[];
}

const rowId = (key: string) => `perm-${key.replace(/[^a-z0-9]/gi, '-')}`;

export default function RoleForm({
    mode,
    role,
    startFrom,
    roles,
    catalog,
    descriptions,
    sensitivePermissions,
    superAdminOnlyPermissions,
    viewerIsSuperAdmin,
    viewerIsAdmin,
    pinnedPermissions,
    adminFloorPermissions,
}: Props) {
    const { errors, auth } = usePage<{ errors: Record<string, string>; auth: Auth }>().props;
    const editing = mode === 'edit' && role !== null;
    const key = draftKey(mode, role?.name ?? null);
    const labels = useMemo(() => flattenCatalog(catalog), [catalog]);

    const ctx = {
        pinned: pinnedPermissions,
        adminFloor: adminFloorPermissions,
        abilities: auth.abilities,
        viewerIsSuperAdmin,
        viewerIsAdmin,
        sensitive: sensitivePermissions,
        superAdminOnly: superAdminOnlyPermissions,
    };
    const saved = role?.permissions ?? [];
    const lockOf = (perm: string) =>
        lockReason(perm, ctx, { kind: 'role', name: role?.name ?? 'new_role', editable: true, held: saved.includes(perm) });

    const [label, setLabel] = useState(role?.label ?? '');
    const [description, setDescription] = useState(role?.description ?? '');
    const [level, setLevel] = useState<'staff' | 'leader'>(role?.level ?? 'staff');
    const [managers, setManagers] = useState(role?.managers_may_assign ?? false);
    const [permissions, setPermissions] = useState<string[]>(saved);
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [closed, setClosed] = useState<Record<string, boolean>>({});
    const [saving, setSaving] = useState(false);
    const [copying, setCopying] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [deleteReason, setDeleteReason] = useState('');
    const [dirty, setDirty] = useState(false);
    const started = useRef(false);

    // Restore what was typed before the password page, or start from another role when "Copy as new role" was used.
    useEffect(() => {
        if (started.current) return;
        started.current = true;
        const kept = loadDraft(window.sessionStorage, key);
        if (kept) {
            setLabel(kept.label);
            setDescription(kept.description);
            setLevel(kept.level);
            setManagers(kept.managers);
            setPermissions(kept.permissions);
            setReason(kept.reason);
            setDirty(true);
        } else if (mode === 'create' && startFrom) {
            const source = roles.find((r) => r.name === startFrom);
            if (source) {
                setPermissions(copyFromRole(Object.keys(labels), source.permissions, [], (perm) => !!lockOf(perm)).next);
                setDirty(true);
            }
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!dirty) return;
        const beforeUnload = (e: BeforeUnloadEvent) => e.preventDefault();
        window.addEventListener('beforeunload', beforeUnload);

        return () => window.removeEventListener('beforeunload', beforeUnload);
    }, [dirty]);

    const touch =
        <T,>(set: (v: T) => void) =>
        (v: T) => {
            set(v);
            setDirty(true);
        };

    const blockers = flagBlockers(permissions, {
        pinned: pinnedPermissions,
        adminFloor: adminFloorPermissions,
        sensitive: sensitivePermissions,
        superAdminOnly: superAdminOnlyPermissions,
    });
    const flagNote = flagRefusal(blockers, (perm) => labels[perm] ?? perm);
    const term = search.trim();
    const groups = Object.entries(catalog).map(([module, perms]) => {
        const keys = Object.keys(perms);
        const rows = keys.filter((k) => matchesSearch(term, k, perms[k], descriptions[k]));

        return { module, perms, keys, rows, selectable: rows.filter((k) => !lockOf(k)) };
    });
    const visible = groups.filter((g) => g.rows.length > 0);
    const areas = groups.filter((g) => g.keys.some((k) => permissions.includes(k))).map((g) => g.module);
    const setAllOpen = (open: boolean) => setClosed(open ? {} : Object.fromEntries(Object.keys(catalog).map((m) => [m, true])));
    const name = label.trim() || (editing ? roleLabel(role.name) : 'New role');
    const canSave = label.trim().length >= 3 && reason.trim().length >= 10 && !saving;
    const holdersNote = role ? holdersBlock(role.holders) : null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Roles', href: '/roles' },
        { title: editing ? name : 'Create role', href: editing ? `/roles/${role.name}/edit` : '/roles/create' },
    ];

    function save() {
        saveDraft(window.sessionStorage, key, { label, description, level, managers, permissions, reason });
        const data = {
            label,
            description,
            level,
            managers_may_assign: managers && !flagNote,
            permissions,
            reason,
            ...(editing ? { version: role.version } : {}),
        };
        const options = {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            // A redirect to the password page also counts as a successful visit, so the draft is dropped only once the role list is shown.
            onSuccess: (page: { component: string }) => {
                if (page.component === 'identity/roles/index') {
                    clearDraft(window.sessionStorage, key);
                    setDirty(false);
                }
            },
        };
        if (editing) router.patch(`/roles/${role.name}`, data, options);
        else router.post('/roles', data, options);
    }

    function confirmDelete() {
        if (!editing) return Promise.resolve();

        return new Promise<void>((resolve) => {
            router.delete(`/roles/${role.name}`, {
                data: { reason: deleteReason },
                onSuccess: (page: { component: string }) => {
                    if (page.component === 'identity/roles/index') clearDraft(window.sessionStorage, key);
                },
                onFinish: () => resolve(),
            });
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editing ? `Edit ${name}` : 'Create role'} />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={editing ? `Edit ${name}` : 'Create role'}
                    description="Give the role a name, choose its level, then switch on what it may do. Nothing is saved until you press Save."
                    action={
                        editing && (
                            <Button variant="outline" className="min-h-11" onClick={() => setDeleting(true)}>
                                <Trash2 aria-hidden /> Delete role
                            </Button>
                        )
                    }
                />

                <div className="mx-auto max-w-4xl space-y-6">
                    <section aria-labelledby="name-heading" className="bg-card space-y-4 rounded-xl border p-5">
                        <h2 id="name-heading" className="text-lg font-semibold">
                            Name and level
                        </h2>
                        <div className="space-y-1">
                            <Label htmlFor="role-label">Name</Label>
                            <Input
                                id="role-label"
                                value={label}
                                onChange={(e) => touch(setLabel)(e.target.value)}
                                maxLength={40}
                                className="min-h-11 sm:max-w-sm"
                                aria-describedby="role-label-hint"
                                aria-invalid={!!errors.label}
                            />
                            <p id="role-label-hint" className="text-muted-foreground text-xs">
                                3 to 40 letters, numbers, spaces or hyphens. The internal name never changes after you create the role.
                            </p>
                            <InputError message={errors.label} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="role-description">Description (optional)</Label>
                            <Textarea
                                id="role-description"
                                value={description}
                                onChange={(e) => touch(setDescription)(e.target.value)}
                                maxLength={200}
                            />
                            <InputError message={errors.description} />
                        </div>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">Level</legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {LEVEL_CHOICES.map((choice) => (
                                    <label
                                        key={choice.value}
                                        className="has-[:checked]:border-primary has-[:checked]:bg-primary/5 flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border p-3"
                                    >
                                        <input
                                            type="radio"
                                            name="level"
                                            value={choice.value}
                                            checked={level === choice.value}
                                            onChange={() => touch(setLevel)(choice.value)}
                                            className="mt-1"
                                        />
                                        <span>
                                            <span className="block text-sm font-medium">{choice.label}</span>
                                            <span className="text-muted-foreground block text-xs">{choice.hint}</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors.level} />
                        </fieldset>
                    </section>

                    <section aria-labelledby="assign-heading" className="bg-card space-y-3 rounded-xl border p-5">
                        <h2 id="assign-heading" className="text-lg font-semibold">
                            Who may hand this role out
                        </h2>
                        <div className="flex items-start gap-3">
                            <span className="flex min-h-11 items-center">
                                <Switch
                                    id="managers"
                                    checked={managers && !flagNote}
                                    disabled={!!flagNote}
                                    onCheckedChange={touch(setManagers)}
                                    aria-describedby="managers-hint"
                                />
                            </span>
                            <div className="space-y-1">
                                <Label htmlFor="managers">Heads and deputies may assign this role</Label>
                                <p id="managers-hint" className="text-muted-foreground text-sm">
                                    Heads and deputies can give this role even if they do not hold all of its permissions. Only tick it for roles you
                                    are happy for them to hand out.
                                </p>
                                {flagNote && <p className="text-sm text-amber-700">{flagNote}</p>}
                                <InputError message={errors.managers_may_assign} />
                            </div>
                        </div>
                    </section>

                    <section aria-labelledby="perm-heading" className="space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 id="perm-heading" className="mr-auto text-lg font-semibold">
                                Permissions <Badge variant="secondary">{permissions.length}</Badge>
                            </h2>
                            <Button variant="outline" className="min-h-11" onClick={() => setCopying(true)}>
                                <Copy aria-hidden /> Start from a role
                            </Button>
                            <Button variant="outline" className="min-h-11" onClick={() => setAllOpen(true)}>
                                <ChevronsUpDown aria-hidden /> Expand all
                            </Button>
                            <Button variant="outline" className="min-h-11" onClick={() => setAllOpen(false)}>
                                <ChevronsDownUp aria-hidden /> Collapse all
                            </Button>
                        </div>
                        <Input
                            aria-label="Search permissions"
                            placeholder="Search by name, description or key…"
                            value={search}
                            onChange={(e) => {
                                setSearch(e.target.value);
                                setClosed({});
                            }}
                            className="min-h-11 sm:max-w-sm"
                        />
                        <InputError message={errors.permissions} />
                        <p className="text-muted-foreground text-sm" role="status" aria-live="polite">
                            {permissions.length === 0
                                ? 'This role will not be able to do anything yet.'
                                : `This role will be able to use ${areas.length} ${areas.length === 1 ? 'area' : 'areas'}: ${areas.join(', ')}.`}
                        </p>

                        {visible.length === 0 ? (
                            <EmptyState
                                title="No permissions found"
                                description={`Nothing matches “${term}”.`}
                                onClearFilters={() => setSearch('')}
                                clearLabel="Clear search"
                            />
                        ) : (
                            <div className="space-y-3">
                                {visible.map(({ module, perms, keys, rows, selectable }) => (
                                    <PermissionGroup
                                        key={module}
                                        id={`group-${module.replace(/[^a-z0-9]/gi, '-')}`}
                                        title={module}
                                        count={`${keys.filter((k) => permissions.includes(k)).length} of ${keys.length}`}
                                        open={closed[module] !== true}
                                        onOpenChange={(o) => setClosed((c) => ({ ...c, [module]: !o }))}
                                        selectAll={{
                                            state: groupState(selectable, permissions),
                                            disabled: selectable.length === 0,
                                            onChange: (on) => touch(setPermissions)(toggleGroup(permissions, selectable, on)),
                                        }}
                                    >
                                        {rows.map((perm) => {
                                            const lock = lockOf(perm);
                                            const sensitive = sensitivePermissions.includes(perm);
                                            const id = rowId(perm);

                                            return (
                                                <li key={perm} className="flex items-start gap-3 p-3">
                                                    <div className="min-w-0 flex-1 space-y-1">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Label htmlFor={id} className="text-sm leading-snug">
                                                                {perms[perm]}
                                                            </Label>
                                                            {sensitive && <Badge variant="outline">Sensitive</Badge>}
                                                        </div>
                                                        {descriptions[perm] && (
                                                            <p id={`${id}-desc`} className="text-muted-foreground text-sm">
                                                                {descriptions[perm]}
                                                            </p>
                                                        )}
                                                        {lock ? (
                                                            <LockNote kind={lock} id={`${id}-lock`} />
                                                        ) : (
                                                            sensitive && <SensitiveNote id={`${id}-lock`} />
                                                        )}
                                                    </div>
                                                    <span className="flex min-h-11 items-center">
                                                        <Switch
                                                            id={id}
                                                            aria-describedby={
                                                                [descriptions[perm] ? `${id}-desc` : '', lock || sensitive ? `${id}-lock` : '']
                                                                    .filter(Boolean)
                                                                    .join(' ') || undefined
                                                            }
                                                            checked={permissions.includes(perm)}
                                                            disabled={!!lock}
                                                            onCheckedChange={(on) =>
                                                                touch(setPermissions)(
                                                                    on ? [...permissions, perm] : permissions.filter((p) => p !== perm),
                                                                )
                                                            }
                                                        />
                                                    </span>
                                                </li>
                                            );
                                        })}
                                    </PermissionGroup>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                <div className="mt-6 sm:sticky sm:bottom-0 sm:z-10">
                    <div className="bg-card mx-auto max-w-4xl space-y-3 rounded-xl border p-4">
                        <ReasonField
                            id="role-reason"
                            value={reason}
                            onChange={touch(setReason)}
                            error={errors.reason ?? errors.version ?? errors.role}
                            hint="Required, at least 10 characters. Saving asks for your password."
                        />
                        <div className="flex flex-wrap gap-2">
                            <Button className="min-h-11" loading={saving} disabled={!canSave} onClick={save}>
                                {editing ? 'Save changes' : 'Create role'}
                            </Button>
                            <Button variant="outline" className="min-h-11" onClick={() => router.visit('/roles')}>
                                Cancel
                            </Button>
                        </div>
                    </div>
                </div>
            </div>

            <CopyFromRoleDialog
                open={copying}
                onOpenChange={setCopying}
                targetName={name}
                sources={roles}
                catalog={catalog}
                draft={permissions}
                isLocked={(perm) => !!lockOf(perm)}
                onApply={touch(setPermissions)}
            />

            <ConfirmDialog
                open={deleting}
                onOpenChange={setDeleting}
                title={`Delete ${name}?`}
                description={
                    holdersNote ?? 'The role is removed for good. Nobody holds it, so nobody loses access. This is recorded in the audit log.'
                }
                confirmLabel="Delete role"
                cancelLabel="Keep role"
                destructive
                confirmDisabled={!!holdersNote || deleteReason.trim().length < 10}
                onConfirm={confirmDelete}
            >
                {!holdersNote && (
                    <ReasonField
                        id="delete-role-reason"
                        value={deleteReason}
                        onChange={setDeleteReason}
                        error={errors.reason}
                        hint="At least 10 characters."
                    />
                )}
            </ConfirmDialog>
        </AppLayout>
    );
}
