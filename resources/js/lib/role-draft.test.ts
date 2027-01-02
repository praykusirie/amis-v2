import { describe, expect, it } from 'vitest';
import { clearDraft, draftKey, loadDraft, saveDraft, type RoleDraft } from './role-draft';

function memory() {
    const data = new Map<string, string>();

    return {
        setItem: (k: string, v: string) => void data.set(k, v),
        getItem: (k: string) => data.get(k) ?? null,
        removeItem: (k: string) => void data.delete(k),
    };
}

const draft: RoleDraft = {
    label: 'Librarian',
    description: 'Runs the library',
    level: 'staff',
    managers: true,
    permissions: ['students.view'],
    reason: 'Needed for library staff',
};

describe('role draft', () => {
    it('keeps a separate draft for each role and for the new-role page', () => {
        expect(draftKey('create', null)).not.toBe(draftKey('edit', 'librarian'));
        expect(draftKey('edit', 'librarian')).not.toBe(draftKey('edit', 'cook'));
    });

    it('round-trips a draft', () => {
        const store = memory();
        saveDraft(store, 'k', draft);
        expect(loadDraft(store, 'k')).toEqual(draft);
    });

    it('returns null for nothing, damage or the wrong shape', () => {
        const store = memory();
        expect(loadDraft(store, 'k')).toBeNull();
        store.setItem('k', '{not json');
        expect(loadDraft(store, 'k')).toBeNull();
        store.setItem('k', JSON.stringify({ label: 'X', level: 'admin', permissions: [] }));
        expect(loadDraft(store, 'k')).toBeNull();
    });

    it('drops non-text permission entries and fills missing optional fields', () => {
        const store = memory();
        store.setItem('k', JSON.stringify({ label: 'X', level: 'leader', permissions: ['a', 7, null] }));
        expect(loadDraft(store, 'k')).toEqual({ label: 'X', description: '', level: 'leader', managers: false, permissions: ['a'], reason: '' });
    });

    it('clears a draft after a successful save', () => {
        const store = memory();
        saveDraft(store, 'k', draft);
        clearDraft(store, 'k');
        expect(loadDraft(store, 'k')).toBeNull();
    });

    it('does not throw when storage refuses', () => {
        const broken = {
            setItem: () => {
                throw new Error('full');
            },
            getItem: () => {
                throw new Error('blocked');
            },
            removeItem: () => {
                throw new Error('blocked');
            },
        };
        expect(() => saveDraft(broken, 'k', draft)).not.toThrow();
        expect(loadDraft(broken, 'k')).toBeNull();
        expect(() => clearDraft(broken, 'k')).not.toThrow();
    });
});
