import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { ChangesBar } from '@/components/identity/changes-bar';
import { CompareRolesTable } from '@/components/identity/compare-roles-table';
import { CopyFromRoleDialog } from '@/components/identity/copy-from-role-dialog';
import { LockNote, SensitiveNote } from '@/components/identity/lock-note';
import { PermissionGroup } from '@/components/identity/permission-group';
import { RoleList } from '@/components/identity/role-list';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useUrlTab } from '@/hooks/use-url-tab';
import AppLayout from '@/layouts/app-layout';
import { diffByModule, diffKeys, effectiveSummary, groupState, lockReason, matchesSearch, toggleGroup } from '@/lib/permissions';
import { roleLabel } from '@/lib/roles';
import { type Auth, type BreadcrumbItem, type PermissionCatalog, type PermissionDescriptions, type RoleColumn } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { ChevronsDownUp, ChevronsUpDown, Copy, Lock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

type Leaving = { kind: 'role'; name: string } | { kind: 'visit'; url: string; replace: boolean } | null;

interface Props {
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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Role permissions', href: '/role-permissions' }];
const VIEWS = ['edit', 'compare'] as const;
const rowId = (key: string) => `perm-${key.replace(/[^a-z0-9]/gi, '-')}`;

export default function RolePermissions({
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
    const names = roles.map((r) => r.name);
    const [selected, setSelected] = useUrlTab(names, roles.find((r) => r.editable)?.name ?? names[0] ?? '', 'role');
    const [view, setView] = useUrlTab(VIEWS, 'edit', 'view');
    const role = roles.find((r) => r.name === selected);
    const roleName = roleLabel(selected);
    const totalPermissions = Object.values(catalog).reduce((n, perms) => n + Object.keys(perms).length, 0);

    // Drafts are kept per role version, so Back/Forward between roles never throws a draft away.
    const [drafts, setDrafts] = useState<Record<string, string[]>>({});
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [changedOnly, setChangedOnly] = useState(false);
    const [closed, setClosed] = useState<Record<string, boolean>>({});
    const [saving, setSaving] = useState(false);
    const [copying, setCopying] = useState(false);
    const [leaving, setLeaving] = useState<Leaving>(null);
    // Set while we re-issue a navigation the user has just confirmed, so the guard lets it through.
    const allowLeave = useRef(false);

    // Reload the draft only when the role or its saved version changes, so a failed save keeps it.
    const draftKey = `${role?.name}:${role?.version}`;
    const [loadedKey, setLoadedKey] = useState(draftKey);

    if (draftKey !== loadedKey) {
        setLoadedKey(draftKey);
        setReason('');
        setChangedOnly(false);
    }

    const saved = role?.permissions ?? [];
    const draft = drafts[draftKey] ?? saved;
    const setDraft = (next: string[]) => setDrafts((d) => ({ ...d, [draftKey]: next }));
    const { added, removed } = diffKeys(saved, draft);
    const changeCount = added.length + removed.length;
    const dirty = changeCount > 0;
    // Every role with an unsaved draft, so leaving the page is guarded even when the open role is clean.
    const pendingChanges = roles.reduce((n, r) => {
        const d = drafts[`${r.name}:${r.version}`];
        const diff = d ? diffKeys(r.permissions, d) : null;

        return n + (diff ? diff.added.length + diff.removed.length : 0);
    }, 0);
    const anyDirty = pendingChanges > 0;
    const changed = new Set([...added, ...removed]);

    useEffect(() => {
        if (!anyDirty) {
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
    }, [anyDirty]);

    function pick(name: string) {
        if (name === selected) return;
        if (dirty) {
            setLeaving({ kind: 'role', name });
        } else {
            setSelected(name);
        }
    }

    function discardAndContinue() {
        if (leaving?.kind === 'role') {
            setDraft(saved);
            setSelected(leaving.name);
        } else if (leaving?.kind === 'visit') {
            allowLeave.current = true;
            router.visit(leaving.url, { replace: leaving.replace, onFinish: () => (allowLeave.current = false) });
        }
    }

    const ctx = {
        pinned: pinnedPermissions,
        adminFloor: adminFloorPermissions,
        abilities: auth.abilities,
        viewerIsSuperAdmin,
        viewerIsAdmin,
        sensitive: sensitivePermissions,
        superAdminOnly: superAdminOnlyPermissions,
    };
    const lockOf = (key: string) =>
        role ? lockReason(key, ctx, { kind: 'role', name: role.name, editable: role.editable, held: saved.includes(key) }) : null;

    function save() {
        router.patch(
            `/role-permissions/${selected}`,
            { permissions: draft, reason, version: role?.version ?? '' },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setReason(''),
            },
        );
    }

    const term = search.trim();
    const isOpen = (module: string) => closed[module] !== true;
    const setAllOpen = (open: boolean) => setClosed(open ? {} : Object.fromEntries(Object.keys(catalog).map((m) => [m, true])));
    const groups = Object.entries(catalog).map(([module, perms]) => {
        const keys = Object.keys(perms);
        const rows = keys.filter((k) => matchesSearch(term, k, perms[k], descriptions[k]) && (!changedOnly || changed.has(k)));

        return { module, perms, keys, rows, selectable: rows.filter((k) => !lockOf(k)) };
    });
    const visible = groups.filter((g) => g.rows.length > 0);
    const clearFilters = () => {
        setSearch('');
        setChangedOnly(false);
    };

    if (roles.length === 0 || !role) {
        return (
            <AppLayout breadcrumbs={breadcrumbs}>
                <Head title="Role permissions" />
                <div className="px-4 py-6 sm:px-6">
                    <ErrorState
                        title="No roles found"
                        message="Role data is missing. Reload the page; if this stays, contact support."
                        onRetry={() => router.reload()}
                    />
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Role permissions" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Role permissions"
                    description="Choose a role, then switch permissions on or off. Nothing is saved until you press Save changes."
                />

                <Tabs value={view} onValueChange={(v) => setView(v as (typeof VIEWS)[number])}>
                    <TabsList className="h-auto max-lg:hidden">
                        <TabsTrigger value="edit" className="min-h-11 px-4">
                            Edit role
                        </TabsTrigger>
                        <TabsTrigger value="compare" className="min-h-11 px-4">
                            Compare roles
                        </TabsTrigger>
                    </TabsList>

                    {view === 'compare' && (
                        <div className="space-y-2 lg:hidden">
                            <p className="text-muted-foreground text-sm">Comparing roles needs a wider screen.</p>
                            <Button variant="outline" className="min-h-11" onClick={() => setView('edit')}>
                                Back to editing
                            </Button>
                        </div>
                    )}

                    <TabsContent value="compare" className="mt-4 max-lg:hidden">
                        <CompareRolesTable roles={roles} catalog={catalog} />
                    </TabsContent>

                    <TabsContent value="edit" className="lg:mt-4">
                        <div className="grid gap-6 md:grid-cols-[16rem_minmax(0,1fr)]">
                            <RoleList roles={roles} selected={selected} total={totalPermissions} onSelect={pick} />

                            <div className="min-w-0 space-y-4">
                                <div>
                                    <h2 className="text-lg font-semibold">{roleName}</h2>
                                    <p className="text-muted-foreground text-sm">
                                        {saved.length} of {totalPermissions} permissions
                                        {dirty && ` saved, ${draft.length} in your draft`}
                                    </p>
                                </div>

                                {!role.editable && (
                                    <p className="bg-muted flex items-start gap-2 rounded-md p-3 text-sm">
                                        <Lock className="mt-0.5 size-4 shrink-0" aria-hidden />
                                        Super admin always has everything and cannot be edited.
                                    </p>
                                )}

                                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                                    <Input
                                        aria-label="Search permissions"
                                        placeholder="Search by name, description or key…"
                                        value={search}
                                        onChange={(e) => {
                                            setSearch(e.target.value);
                                            setClosed({});
                                        }}
                                        className="min-h-11 sm:w-72"
                                    />
                                    <div className="flex min-h-11 items-center gap-2">
                                        <Switch id="changed-only" checked={changedOnly} onCheckedChange={setChangedOnly} />
                                        <Label htmlFor="changed-only">Changed only</Label>
                                    </div>
                                    <div className="flex flex-wrap gap-2 sm:ml-auto">
                                        <Button variant="outline" className="min-h-11" onClick={() => setAllOpen(true)}>
                                            <ChevronsUpDown aria-hidden /> Expand all
                                        </Button>
                                        <Button variant="outline" className="min-h-11" onClick={() => setAllOpen(false)}>
                                            <ChevronsDownUp aria-hidden /> Collapse all
                                        </Button>
                                        {role.editable && (
                                            <Button variant="outline" className="min-h-11" onClick={() => setCopying(true)}>
                                                <Copy aria-hidden /> Copy from…
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                <p className="sr-only" role="status" aria-live="polite">
                                    {changeCount === 0 ? 'No unsaved changes' : `${changeCount} unsaved ${changeCount === 1 ? 'change' : 'changes'}`}
                                </p>

                                {visible.length === 0 ? (
                                    <EmptyState
                                        title={term ? 'No permissions found' : 'No changes yet'}
                                        description={term ? `Nothing matches “${term}”.` : 'Switch a permission on or off and it will show here.'}
                                        onClearFilters={clearFilters}
                                        clearLabel={term ? 'Clear search' : 'Show all permissions'}
                                    />
                                ) : (
                                    <div className="space-y-3">
                                        {visible.map(({ module, perms, keys, rows, selectable }) => {
                                            const held = keys.filter((k) => role.name === 'super_admin' || draft.includes(k)).length;

                                            return (
                                                <PermissionGroup
                                                    key={module}
                                                    id={`group-${module.replace(/[^a-z0-9]/gi, '-')}`}
                                                    title={module}
                                                    count={`${held} of ${keys.length}`}
                                                    open={isOpen(module)}
                                                    onOpenChange={(o) => setClosed((c) => ({ ...c, [module]: !o }))}
                                                    selectAll={{
                                                        state: groupState(selectable, draft),
                                                        disabled: selectable.length === 0,
                                                        onChange: (on) => setDraft(toggleGroup(draft, selectable, on)),
                                                    }}
                                                >
                                                    {rows.map((key) => {
                                                        const lock = lockOf(key);
                                                        const sensitive = sensitivePermissions.includes(key);
                                                        const id = rowId(key);

                                                        return (
                                                            <li key={key} className="flex items-start gap-3 p-3">
                                                                <div className="min-w-0 flex-1 space-y-1">
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <Label htmlFor={id} className="text-sm leading-snug">
                                                                            {perms[key]}
                                                                        </Label>
                                                                        {sensitive && <Badge variant="outline">Sensitive</Badge>}
                                                                        {changed.has(key) && <Badge variant="secondary">Changed</Badge>}
                                                                    </div>
                                                                    {descriptions[key] && (
                                                                        <p id={`${id}-desc`} className="text-muted-foreground text-sm">
                                                                            {descriptions[key]}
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
                                                                            [
                                                                                descriptions[key] ? `${id}-desc` : '',
                                                                                lock || sensitive ? `${id}-lock` : '',
                                                                            ]
                                                                                .filter(Boolean)
                                                                                .join(' ') || undefined
                                                                        }
                                                                        checked={role.name === 'super_admin' || draft.includes(key)}
                                                                        disabled={!!lock}
                                                                        onCheckedChange={(on) =>
                                                                            setDraft(on ? [...draft, key] : draft.filter((p) => p !== key))
                                                                        }
                                                                    />
                                                                </span>
                                                            </li>
                                                        );
                                                    })}
                                                </PermissionGroup>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        </div>

                        {dirty && (
                            <div className="sticky bottom-0 z-10 mt-6">
                                <ChangesBar
                                    roleName={roleName}
                                    count={changeCount}
                                    diff={diffByModule(catalog, saved, draft)}
                                    summary={effectiveSummary(catalog, saved, draft)}
                                    reason={reason}
                                    onReason={setReason}
                                    reasonError={errors.reason}
                                    error={errors.permissions ?? errors.version}
                                    saving={saving}
                                    onSave={save}
                                    onDiscard={() => setDraft(saved)}
                                />
                            </div>
                        )}
                    </TabsContent>
                </Tabs>
            </div>

            <CopyFromRoleDialog
                open={copying}
                onOpenChange={setCopying}
                targetName={roleName}
                sources={roles.filter((r) => r.name !== selected)}
                catalog={catalog}
                draft={draft}
                isLocked={(key) => !!lockOf(key)}
                onApply={setDraft}
            />

            <ConfirmDialog
                open={!!leaving}
                onOpenChange={(o) => !o && setLeaving(null)}
                title="Discard unsaved permission changes?"
                description={`You have ${pendingChanges} unsaved ${pendingChanges === 1 ? 'change' : 'changes'}${leaving?.kind === 'role' ? ` to ${roleName}` : ''}. Leaving now will lose ${pendingChanges === 1 ? 'it' : 'them'}.`}
                confirmLabel="Discard changes"
                cancelLabel="Keep editing"
                destructive
                onConfirm={discardAndContinue}
            />
        </AppLayout>
    );
}
