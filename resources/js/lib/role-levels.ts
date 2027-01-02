/** Levels of roles as people read them. The server maps a level to a rank; the screens only show it. */
export type RoleLevelKey = 'owner' | 'admin' | 'head' | 'deputy' | 'leader' | 'staff' | 'parent';

export interface RoleLevel {
    key: RoleLevelKey;
    label: string;
}

/** The label for a stored rank (see config permissions_catalog ladder): 100 owner, 90 admin, 70 head, 50 deputy, 30 leader, 10 staff, 0 parent. */
export function roleLevel(rank: number): RoleLevel {
    if (rank >= 100) return { key: 'owner', label: 'Owner' };
    if (rank >= 90) return { key: 'admin', label: 'Admin' };
    if (rank >= 70) return { key: 'head', label: 'Head' };
    if (rank >= 50) return { key: 'deputy', label: 'Deputy' };
    if (rank >= 30) return { key: 'leader', label: 'Leader' };
    if (rank >= 10) return { key: 'staff', label: 'Staff' };

    return { key: 'parent', label: 'Parent' };
}

/** The two levels a custom role can have. */
export const LEVEL_CHOICES: { value: 'staff' | 'leader'; label: string; hint: string }[] = [
    { value: 'staff', label: 'Staff', hint: 'Teaching and office roles. Heads, deputies and admins can manage the people who hold it.' },
    {
        value: 'leader',
        label: 'Leader',
        hint: 'Sits below deputies. It only changes who may manage the people who hold it; it never gives access to more classes or sections.',
    },
];

export interface FlagLists {
    pinned: string[];
    adminFloor: string[];
    sensitive: string[];
    superAdminOnly: string[];
}

/** Permissions in the draft that heads and deputies must not hand out, so the role cannot be flagged "managers may assign". */
export function flagBlockers(permissions: string[], lists: FlagLists): string[] {
    const blocked = new Set([...lists.pinned, ...lists.adminFloor, ...lists.sensitive, ...lists.superAdminOnly]);

    return permissions.filter((key) => blocked.has(key));
}

/** The reason text, with at most three permission names (same wording as the server). */
export function flagRefusal(blockers: string[], label: (key: string) => string): string | null {
    if (blockers.length === 0) return null;
    const shown = blockers.slice(0, 3).map(label).join(', ');
    const more = blockers.length > 3 ? ` and ${blockers.length - 3} more` : '';

    return `This role holds ${shown}${more} that managers may not hand out, so it cannot be flagged.`;
}

/** "3 people hold this role. Move them first." */
export function holdersBlock(count: number): string | null {
    if (count <= 0) return null;

    return `${count} ${count === 1 ? 'person holds' : 'people hold'} this role. Move them first.`;
}

/** The number of people for the list: nothing is shown for a role the viewer may not manage. */
export function holdersText(count: number | null): string {
    if (count === null) return '—';

    return count === 1 ? '1 person' : `${count} people`;
}
