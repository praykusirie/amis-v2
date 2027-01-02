/**
 * Saving a role asks for the password again, which sends the person to the confirm page and back. The draft is kept in the
 * browser session for that trip so nothing they typed is lost; it is removed after a successful save.
 */
export interface RoleDraft {
    label: string;
    description: string;
    level: 'staff' | 'leader';
    managers: boolean;
    permissions: string[];
    reason: string;
}

const PREFIX = 'role-form-draft:';

export function draftKey(mode: 'create' | 'edit', name: string | null): string {
    return `${PREFIX}${mode}:${name ?? 'new'}`;
}

export function saveDraft(store: Pick<Storage, 'setItem'>, key: string, draft: RoleDraft): void {
    try {
        store.setItem(key, JSON.stringify(draft));
    } catch {
        // Storage full or blocked: the form still works, it just cannot survive the password trip.
    }
}

/** The kept draft, or null when there is none or it is damaged. */
export function loadDraft(store: Pick<Storage, 'getItem'>, key: string): RoleDraft | null {
    try {
        const raw = store.getItem(key);
        if (!raw) return null;
        const d = JSON.parse(raw) as Partial<RoleDraft>;
        if (typeof d.label !== 'string' || !Array.isArray(d.permissions) || (d.level !== 'staff' && d.level !== 'leader')) return null;

        return {
            label: d.label,
            description: typeof d.description === 'string' ? d.description : '',
            level: d.level,
            managers: d.managers === true,
            permissions: d.permissions.filter((p): p is string => typeof p === 'string'),
            reason: typeof d.reason === 'string' ? d.reason : '',
        };
    } catch {
        return null;
    }
}

export function clearDraft(store: Pick<Storage, 'removeItem'>, key: string): void {
    try {
        store.removeItem(key);
    } catch {
        // Nothing to clear.
    }
}
