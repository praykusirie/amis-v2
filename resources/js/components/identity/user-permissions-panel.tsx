import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { LockNote, RefusalNote, SensitiveNote } from '@/components/identity/lock-note';
import { PermissionGroup } from '@/components/identity/permission-group';
import ReasonField from '@/components/identity/reason-field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { previewChange, previewReset, resetSentence, serverRefusal, type PanelAction, type PermissionRefusals } from '@/lib/permission-preview';
import { flattenCatalog, lockReason, matchesSearch } from '@/lib/permissions';
import { type Auth, type PermissionCatalog, type PermissionDescriptions, type PermissionSource } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Ban, CircleMinus, Plus, ShieldCheck, type LucideIcon } from 'lucide-react';
import { useState } from 'react';

interface Props {
    staffId: number;
    staffName: string;
    /** The server's words for why a switch is off, per action. Null for old callers. */
    refusals?: PermissionRefusals;
    catalog: PermissionCatalog;
    descriptions: PermissionDescriptions;
    sources: Record<string, PermissionSource>;
    /** Pinned plus sensitive keys (sent together by the server). */
    sensitive: string[];
    pinned: string[];
    viewerIsSuperAdmin: boolean;
    viewerIsAdmin: boolean;
    version: string;
}

const SOURCE: Record<PermissionSource, { label: string; icon: LucideIcon }> = {
    role_default: { label: 'Role default', icon: ShieldCheck },
    extra_grant: { label: 'Extra grant', icon: Plus },
    revoked: { label: 'Revoked', icon: Ban },
    none: { label: 'Not held', icon: CircleMinus },
};

type Filter = 'all' | 'held' | 'not_held' | 'extra_grant' | 'revoked';
const FILTERS: Record<Filter, string> = {
    all: 'All permissions',
    held: 'Held',
    not_held: 'Not held',
    extra_grant: 'Extra grants',
    revoked: 'Revoked',
};

const isHeld = (source: PermissionSource) => source === 'role_default' || source === 'extra_grant';
const passes = (filter: Filter, source: PermissionSource) =>
    filter === 'all' || (filter === 'held' ? isHeld(source) : filter === 'not_held' ? !isHeld(source) : source === filter);

export default function UserPermissionsPanel({
    staffId,
    staffName,
    refusals,
    catalog,
    descriptions,
    sources,
    sensitive,
    pinned,
    viewerIsSuperAdmin,
    viewerIsAdmin,
    version,
}: Props) {
    const { errors, auth } = usePage<{ errors: Record<string, string>; auth: Auth }>().props;
    const [reason, setReason] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<Filter>('all');
    const [closed, setClosed] = useState<Record<string, boolean>>({});
    const [resetting, setResetting] = useState(false);
    const [pending, setPending] = useState<{ action: PanelAction; key: string } | null>(null);
    const labels = flattenCatalog(catalog);
    const ctx = { pinned, adminFloor: [], abilities: auth.abilities, viewerIsSuperAdmin, viewerIsAdmin, sensitive, superAdminOnly: [] };

    const groups = Object.entries(catalog)
        .map(([module, perms]) => ({
            module,
            perms,
            rows: Object.keys(perms).filter((k) => matchesSearch(search, k, perms[k], descriptions[k]) && passes(filter, sources[k] ?? 'none')),
        }))
        .filter((g) => g.rows.length > 0);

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
                    placeholder="Search by name, description or key…"
                    value={search}
                    onChange={(e) => {
                        setSearch(e.target.value);
                        setClosed({});
                    }}
                    className="min-h-11 sm:w-72"
                />
                <Select value={filter} onValueChange={(v) => setFilter(v as Filter)}>
                    <SelectTrigger className="min-h-11 sm:w-52" aria-label="Show">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(FILTERS).map(([value, label]) => (
                            <SelectItem key={value} value={value}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button variant="outline" className="min-h-11 sm:ml-auto" onClick={() => setResetting(true)}>
                    Reset to role defaults
                </Button>
            </div>
            <InputError message={errors.permission ?? errors.version} />

            {groups.length === 0 ? (
                <EmptyState
                    title="No permissions found"
                    description="Nothing matches your search and filter."
                    onClearFilters={() => {
                        setSearch('');
                        setFilter('all');
                    }}
                    clearLabel="Clear search"
                />
            ) : (
                <div className="space-y-3">
                    {groups.map(({ module, perms, rows }) => (
                        <PermissionGroup
                            key={module}
                            id={`user-group-${module.replace(/[^a-z0-9]/gi, '-')}`}
                            title={module}
                            count={`${Object.keys(perms).filter((k) => isHeld(sources[k] ?? 'none')).length} of ${Object.keys(perms).length}`}
                            open={closed[module] !== true}
                            onOpenChange={(o) => setClosed((c) => ({ ...c, [module]: !o }))}
                        >
                            {rows.map((key) => {
                                const source = sources[key] ?? 'none';
                                const held = isHeld(source);
                                const action: PanelAction = held ? 'revoke' : 'grant';
                                const refusal = serverRefusal(refusals, action, key);
                                const lock = refusal ? null : lockReason(key, ctx, { kind: 'person', held });
                                const { label, icon: SourceIcon } = SOURCE[source];

                                return (
                                    <li key={key} className="flex flex-wrap items-start gap-3 p-3">
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-sm font-medium">{perms[key]}</span>
                                                {sensitive.includes(key) && <Badge variant="outline">Sensitive</Badge>}
                                                <Badge variant={held ? 'default' : 'secondary'} className="gap-1">
                                                    <SourceIcon className="size-3" aria-hidden />
                                                    {label}
                                                </Badge>
                                            </div>
                                            {descriptions[key] && <p className="text-muted-foreground text-sm">{descriptions[key]}</p>}
                                            {refusal ? (
                                                <RefusalNote text={refusal} />
                                            ) : lock ? (
                                                <LockNote kind={lock} />
                                            ) : (
                                                !held && sensitive.includes(key) && <SensitiveNote />
                                            )}
                                        </div>
                                        <Button
                                            variant="ghost"
                                            className="min-h-11 w-20"
                                            disabled={!!lock || !!refusal}
                                            aria-label={`${held ? 'Revoke' : 'Grant'} ${perms[key]}`}
                                            onClick={() => setPending({ action, key })}
                                        >
                                            {held ? 'Revoke' : 'Grant'}
                                        </Button>
                                    </li>
                                );
                            })}
                        </PermissionGroup>
                    ))}
                </div>
            )}

            <ConfirmDialog
                open={resetting}
                onOpenChange={setResetting}
                title="Reset to role defaults?"
                description={resetSentence(staffName, previewReset(labels, sources))}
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

            <ConfirmDialog
                open={pending !== null}
                onOpenChange={(o) => !o && setPending(null)}
                title={
                    pending?.action === 'grant'
                        ? `Give ${labels[pending.key] ?? ''} to ${staffName}?`
                        : `Take away ${pending ? (labels[pending.key] ?? '') : ''} from ${staffName}?`
                }
                description={pending ? previewChange(staffName, pending.action, labels[pending.key] ?? pending.key) : ''}
                confirmLabel={pending?.action === 'grant' ? 'Give permission' : 'Take away permission'}
                cancelLabel="Keep as it is"
                destructive={pending?.action === 'revoke'}
                onConfirm={() =>
                    new Promise<void>((resolve) => {
                        if (!pending) return resolve();
                        router.post(
                            `/staff/${staffId}/permissions/${pending.action}`,
                            { permission: pending.key, reason: reason || null, version },
                            { preserveScroll: true, onSuccess: () => setReason(''), onFinish: () => resolve() },
                        );
                    })
                }
            />
        </section>
    );
}
