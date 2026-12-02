import { LayoutGrid, Users } from 'lucide-react';
import { describe, expect, it } from 'vitest';
import { type AppNavGroup, filterNav } from '../filter-nav';

const dashboardItem = { title: 'Dashboard', routeName: 'dashboard', icon: LayoutGrid };
const usersItem = { title: 'Users', routeName: 'users.index', icon: Users, permission: 'users.view' };

describe('filterNav', () => {
    it('passes all items when none have a permission', () => {
        const groups: AppNavGroup[] = [{ title: 'Main', items: [dashboardItem] }];
        expect(filterNav(groups, [])).toHaveLength(1);
        expect(filterNav(groups, [])[0].items).toHaveLength(1);
    });

    it('drops an item whose permission is not in abilities', () => {
        const groups: AppNavGroup[] = [{ title: 'Main', items: [dashboardItem, usersItem] }];
        const result = filterNav(groups, []);
        expect(result[0].items).toHaveLength(1);
        expect(result[0].items[0].title).toBe('Dashboard');
    });

    it('includes an item when its permission is in abilities', () => {
        const groups: AppNavGroup[] = [{ title: 'Admin', items: [usersItem] }];
        const result = filterNav(groups, ['users.view']);
        expect(result).toHaveLength(1);
        expect(result[0].items[0].title).toBe('Users');
    });

    it('drops a group that becomes empty after filtering', () => {
        const groups: AppNavGroup[] = [
            { title: 'Main', items: [dashboardItem] },
            { title: 'Admin', items: [usersItem] },
        ];
        const result = filterNav(groups, []);
        expect(result).toHaveLength(1);
        expect(result[0].title).toBe('Main');
    });

    it('returns empty array when all groups are filtered out', () => {
        const groups: AppNavGroup[] = [{ title: 'Admin', items: [usersItem] }];
        expect(filterNav(groups, [])).toHaveLength(0);
    });
});
