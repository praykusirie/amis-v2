import { type LucideIcon } from 'lucide-react';

export interface AppNavItem {
    title: string;
    routeName: string;
    icon: LucideIcon;
    /** A list means any one of them is enough. */
    permission?: string | string[];
    section?: string;
    /** Shown only to accounts linked as guardians (the parent menu). Staff menus never set it. */
    guardianOnly?: boolean;
    keywords?: string[];
    children?: AppNavItem[];
}

export interface AppNavGroup {
    title: string;
    items: AppNavItem[];
    /** Set false to prevent the group from being collapsed by the user. */
    collapsible?: false;
}

/**
 * Filters nav groups and their nested children by user abilities.
 *
 * Rules:
 * - An item with no permission is always kept.
 * - An item with a permission is kept only if that permission is in abilities.
 * - Children are filtered recursively by the same rules.
 * - A parent with its own routeName is kept even if all children are filtered out.
 * - A parent with no routeName is dropped when all its children are filtered out.
 * - A group is dropped when it becomes empty.
 *
 * NOTE: hiding a menu item is NOT security.
 * Every route must still be authorized server-side by Policies.
 */
export function filterNav(groups: AppNavGroup[], abilities: string[], isGuardian = false): AppNavGroup[] {
    return groups
        .map((group) => ({
            ...group,
            items: filterItems(group.items, abilities, isGuardian),
        }))
        .filter((group) => group.items.length > 0);
}

function filterItems(items: AppNavItem[], abilities: string[], isGuardian: boolean): AppNavItem[] {
    return items
        .map((item) => {
            const filteredChildren = item.children ? filterItems(item.children, abilities, isGuardian) : undefined;

            return { ...item, children: filteredChildren };
        })
        .filter((item) => {
            if (item.guardianOnly && !isGuardian) {
                return false;
            }
            const ownAllowed = !item.permission || [item.permission].flat().some((p) => abilities.includes(p));
            if (!ownAllowed) {
                return false;
            }
            // A parent with no routeName must have at least one surviving child.
            if (!item.routeName && (!item.children || item.children.length === 0)) {
                return false;
            }
            return true;
        });
}
