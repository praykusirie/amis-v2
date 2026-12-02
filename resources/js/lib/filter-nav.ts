import { type LucideIcon } from 'lucide-react';

export interface AppNavItem {
    title: string;
    routeName: string;
    icon: LucideIcon;
    // Task 2.1 will populate these; they are typed here but not yet enforced by filterNav.
    permission?: string;
    section?: string;
}

export interface AppNavGroup {
    title: string;
    items: AppNavItem[];
}

/**
 * Filters nav groups by user abilities.
 * Drops items whose `permission` is not in `abilities`.
 * Drops groups that become empty after filtering.
 *
 * NOTE: hiding a menu item is NOT security.
 * Every route must still be authorized server-side by Policies (task 2.x).
 * This function will be wired to real abilities in task 2.1.
 */
export function filterNav(groups: AppNavGroup[], abilities: string[]): AppNavGroup[] {
    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => !item.permission || abilities.includes(item.permission)),
        }))
        .filter((group) => group.items.length > 0);
}
