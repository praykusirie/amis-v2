import { type PermissionCatalog } from '@/types';

/** Pure helpers for the permission screens. Kept free of React so they can be unit tested. */

export type LockKind = 'super_admin' | 'pinned' | 'admin_floor' | 'parent' | 'not_held' | 'admin_only' | 'super_admin_only';

export const LOCK_TEXT: Record<LockKind, string> = {
    super_admin: 'Super admin always has everything.',
    pinned: 'Pinned: only super admin can change this.',
    admin_floor: 'Only admin can hold this.',
    parent: 'Parent role cannot hold this.',
    not_held: "You don't hold this, so you can't grant it.",
    admin_only: 'Only admin can change this.',
    super_admin_only: 'Only super admin can give this to this role.',
};

export const SENSITIVE_TEXT = 'Needs password and a reason to grant.';

export interface LockContext {
    pinned: string[];
    adminFloor: string[];
    /** The viewer's own permission keys (auth.abilities). */
    abilities: string[];
    viewerIsSuperAdmin: boolean;
    viewerIsAdmin: boolean;
    /** Sensitive keys: only admin may change them. */
    sensitive: string[];
    /** Keys only super admin may give to a role other than admin (two-factor-when-granted list). */
    superAdminOnly: string[];
}

export interface RoleTarget {
    kind: 'role';
    name: string;
    editable: boolean;
    /** Held in the saved role (not the draft): the server compares against the saved set. */
    held: boolean;
}

export interface PersonTarget {
    kind: 'person';
    held: boolean;
}

/** Why a permission cannot be changed here, or null when it can. Mirrors the server rules; the server still decides. */
export function lockReason(key: string, ctx: LockContext, target: RoleTarget | PersonTarget): LockKind | null {
    const mayGrant = ctx.viewerIsSuperAdmin || ctx.abilities.includes(key);

    if (target.kind === 'role') {
        if (!target.editable) return 'super_admin';
        // Pinned permissions cannot be added to or removed from any role.
        if (ctx.pinned.includes(key)) return 'pinned';
        if (!ctx.viewerIsAdmin && ctx.sensitive.includes(key)) return 'admin_only';
        if (!target.held) {
            if (target.name === 'parent') return 'parent';
            if (target.name !== 'admin' && ctx.adminFloor.includes(key)) return 'admin_floor';
            if (target.name !== 'admin' && !ctx.viewerIsSuperAdmin && ctx.superAdminOnly.includes(key)) return 'super_admin_only';
            if (!mayGrant) return 'not_held';
        }

        return null;
    }

    // Per person: only granting is restricted. Revoking is left to the server rules.
    if (!target.held) {
        if (ctx.pinned.includes(key) && !ctx.viewerIsSuperAdmin) return 'pinned';
        if (!ctx.viewerIsAdmin && ctx.sensitive.includes(key)) return 'admin_only';
        if (!mayGrant) return 'not_held';
    }

    return null;
}

export function flattenCatalog(catalog: PermissionCatalog): Record<string, string> {
    return Object.assign({}, ...Object.values(catalog));
}

/** Case-insensitive match over label, description and key. An empty term matches everything. */
export function matchesSearch(term: string, key: string, label: string, description = ''): boolean {
    const t = term.trim().toLowerCase();

    return t === '' || `${label} ${description} ${key}`.toLowerCase().includes(t);
}

export type GroupState = 'none' | 'some' | 'all';

/** State of a group's select-all box. Only unlocked keys count: locked rows can never change. */
export function groupState(selectableKeys: string[], draft: string[]): GroupState {
    const on = selectableKeys.filter((k) => draft.includes(k)).length;

    if (selectableKeys.length === 0 || on === 0) return 'none';

    return on === selectableKeys.length ? 'all' : 'some';
}

/** Turn every unlocked key in the group on or off. Locked keys keep whatever the draft has. */
export function toggleGroup(draft: string[], selectableKeys: string[], on: boolean): string[] {
    const rest = draft.filter((k) => !selectableKeys.includes(k));

    return on ? [...rest, ...selectableKeys] : rest;
}

export function diffKeys(saved: string[], draft: string[]): { added: string[]; removed: string[] } {
    return { added: draft.filter((k) => !saved.includes(k)), removed: saved.filter((k) => !draft.includes(k)) };
}

export interface ModuleDiff {
    module: string;
    added: string[];
    removed: string[];
}

/** Human labels grouped by module, in catalog order. Modules with no change are left out. */
export function diffByModule(catalog: PermissionCatalog, saved: string[], draft: string[]): ModuleDiff[] {
    const { added, removed } = diffKeys(saved, draft);

    return Object.entries(catalog)
        .map(([module, perms]) => ({
            module,
            added: Object.keys(perms)
                .filter((k) => added.includes(k))
                .map((k) => perms[k]),
            removed: Object.keys(perms)
                .filter((k) => removed.includes(k))
                .map((k) => perms[k]),
        }))
        .filter((m) => m.added.length + m.removed.length > 0);
}

export interface ModuleSummary {
    module: string;
    held: number;
    total: number;
    /** Labels newly added compared with the saved role. */
    added: string[];
}

/** "After saving, X will be able to…": per module counts of what the draft holds, plus the new ones. */
export function effectiveSummary(catalog: PermissionCatalog, saved: string[], draft: string[]): ModuleSummary[] {
    return Object.entries(catalog)
        .map(([module, perms]) => {
            const keys = Object.keys(perms);

            return {
                module,
                held: keys.filter((k) => draft.includes(k)).length,
                total: keys.length,
                added: keys.filter((k) => draft.includes(k) && !saved.includes(k)).map((k) => perms[k]),
            };
        })
        .filter((m) => m.held > 0 || m.added.length > 0);
}

/**
 * Copy another role's permissions into a draft. Unlocked keys follow the source; locked keys keep the
 * draft's value. `skipped` lists locked keys where the source differs, so the dialog can say so.
 */
export function copyFromRole(
    allKeys: string[],
    source: string[],
    draft: string[],
    isLocked: (key: string) => boolean,
): { next: string[]; skipped: string[] } {
    const next: string[] = [];
    const skipped: string[] = [];

    for (const key of allKeys) {
        if (isLocked(key)) {
            if (draft.includes(key)) next.push(key);
            if (source.includes(key) !== draft.includes(key)) skipped.push(key);
        } else if (source.includes(key)) {
            next.push(key);
        }
    }

    return { next, skipped };
}
