import { describe, expect, it } from 'vitest';
import { copyFromRole, diffByModule, effectiveSummary, groupState, lockReason, matchesSearch, toggleGroup, type LockContext } from './permissions';

const ctx: LockContext = {
    pinned: ['roles.manage'],
    adminFloor: ['files.download'],
    abilities: ['a', 'b', 'files.download'],
    viewerIsSuperAdmin: false,
    viewerIsAdmin: true,
    sensitive: ['sens'],
    superAdminOnly: ['2fa'],
};
const role = (name: string, held = false, editable = true) => ({ kind: 'role' as const, name, editable, held });

describe('lockReason (role)', () => {
    it('locks super_admin first', () => expect(lockReason('a', ctx, role('super_admin', true, false))).toBe('super_admin'));
    it('locks pinned even when held', () => expect(lockReason('roles.manage', ctx, role('admin', true))).toBe('pinned'));
    it('locks parent additions but not removals', () => {
        expect(lockReason('a', ctx, role('parent'))).toBe('parent');
        expect(lockReason('a', ctx, role('parent', true))).toBeNull();
    });
    it('locks the admin floor below admin only', () => {
        expect(lockReason('files.download', ctx, role('head_of_primary'))).toBe('admin_floor');
        expect(lockReason('files.download', ctx, role('admin'))).toBeNull();
    });
    it('locks what the viewer does not hold, unless super admin', () => {
        expect(lockReason('z', ctx, role('head_of_primary'))).toBe('not_held');
        expect(lockReason('z', { ...ctx, viewerIsSuperAdmin: true }, role('head_of_primary'))).toBeNull();
        expect(lockReason('z', ctx, role('head_of_primary', true))).toBeNull();
    });
});

describe('lockReason (extra server rules)', () => {
    it('locks sensitive keys for a viewer who is not admin', () => {
        const nonAdmin = { ...ctx, viewerIsAdmin: false, abilities: ['sens'] };
        expect(lockReason('sens', nonAdmin, role('head_of_primary', true))).toBe('admin_only');
        expect(lockReason('sens', ctx, role('head_of_primary', true))).toBeNull();
        expect(lockReason('sens', nonAdmin, { kind: 'person', held: false })).toBe('admin_only');
    });
    it('locks two-factor keys on roles below admin unless super admin', () => {
        const c = { ...ctx, abilities: ['2fa'] };
        expect(lockReason('2fa', c, role('head_of_primary'))).toBe('super_admin_only');
        expect(lockReason('2fa', c, role('admin'))).toBeNull();
        expect(lockReason('2fa', { ...c, viewerIsSuperAdmin: true }, role('head_of_primary'))).toBeNull();
        expect(lockReason('2fa', c, role('head_of_primary', true))).toBeNull();
    });
});

describe('lockReason (person)', () => {
    it('locks pinned grants for non super admin only', () => {
        expect(lockReason('roles.manage', { ...ctx, abilities: ['roles.manage'] }, { kind: 'person', held: false })).toBe('pinned');
        expect(lockReason('roles.manage', { ...ctx, viewerIsSuperAdmin: true }, { kind: 'person', held: false })).toBeNull();
    });
    it('never locks a revoke', () => expect(lockReason('roles.manage', ctx, { kind: 'person', held: true })).toBeNull());
    it('locks a grant the viewer does not hold', () => expect(lockReason('z', ctx, { kind: 'person', held: false })).toBe('not_held'));
});

describe('groups', () => {
    it('reports none, some and all over unlocked keys', () => {
        expect(groupState(['a', 'b'], [])).toBe('none');
        expect(groupState(['a', 'b'], ['a'])).toBe('some');
        expect(groupState(['a', 'b'], ['a', 'b', 'x'])).toBe('all');
        expect(groupState([], ['a'])).toBe('none');
    });
    it('toggles only the unlocked keys and keeps the rest', () => {
        expect(toggleGroup(['locked', 'x'], ['a', 'b'], true).sort()).toEqual(['a', 'b', 'locked', 'x']);
        expect(toggleGroup(['locked', 'a', 'b'], ['a', 'b'], false)).toEqual(['locked']);
    });
});

describe('search', () => {
    it('matches label, description and key', () => {
        expect(matchesSearch('marks', 'results.save', 'Enter and edit marks', '')).toBe(true);
        expect(matchesSearch('window', 'results.save', 'x', 'Open the window')).toBe(true);
        expect(matchesSearch('RESULTS.', 'results.save', 'x')).toBe(true);
        expect(matchesSearch('nope', 'results.save', 'x', 'y')).toBe(false);
        expect(matchesSearch('  ', 'k', 'l')).toBe(true);
    });
});

describe('diff and summary', () => {
    const catalog = { One: { a: 'Alpha', b: 'Beta' }, Two: { c: 'Gamma' } };
    it('groups human labels by module and drops unchanged modules', () => {
        expect(diffByModule(catalog, ['a'], ['b'])).toEqual([{ module: 'One', added: ['Beta'], removed: ['Alpha'] }]);
    });
    it('summarises held counts and newly added labels', () => {
        expect(effectiveSummary(catalog, ['a'], ['a', 'c'])).toEqual([
            { module: 'One', held: 1, total: 2, added: [] },
            { module: 'Two', held: 1, total: 1, added: ['Gamma'] },
        ]);
    });
});

describe('copyFromRole', () => {
    it('never loads a locked permission and reports what it skipped', () => {
        const locked = (k: string) => k === 'lock';
        const { next, skipped } = copyFromRole(['a', 'b', 'lock', 'held'], ['a', 'lock'], ['b', 'held'], (k) => locked(k) || k === 'held');
        expect(next.sort()).toEqual(['a', 'held']);
        expect(skipped.sort()).toEqual(['held', 'lock']);
    });
});
