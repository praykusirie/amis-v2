import { describe, expect, it } from 'vitest';
import { type AppNavGroup, type AppNavItem, filterNav } from './filter-nav';

const icon = {} as AppNavItem['icon'];

describe('filterNav', () => {
    it('keeps an item with no permission', () => {
        const groups: AppNavGroup[] = [{ title: 'G', items: [{ title: 'Dashboard', routeName: 'dashboard', icon }] }];
        expect(filterNav(groups, [])).toHaveLength(1);
    });

    it('drops an item whose permission is absent from abilities', () => {
        const groups: AppNavGroup[] = [{ title: 'G', items: [{ title: 'Staff', routeName: 'staff.index', icon, permission: 'staff.view' }] }];
        expect(filterNav(groups, [])).toHaveLength(0);
    });

    it('keeps an item whose permission is present in abilities', () => {
        const groups: AppNavGroup[] = [{ title: 'G', items: [{ title: 'Staff', routeName: 'staff.index', icon, permission: 'staff.view' }] }];
        const result = filterNav(groups, ['staff.view']);
        expect(result).toHaveLength(1);
        expect(result[0].items).toHaveLength(1);
    });

    it('drops an empty group after filtering', () => {
        const groups: AppNavGroup[] = [{ title: 'G', items: [{ title: 'Staff', routeName: 'staff.index', icon, permission: 'staff.view' }] }];
        expect(filterNav(groups, [])).toHaveLength(0);
    });

    it('drops a child without permission but keeps the parent when it has its own routeName', () => {
        const groups: AppNavGroup[] = [
            {
                title: 'G',
                items: [
                    {
                        title: 'Students',
                        routeName: 'students.index',
                        icon,
                        permission: 'students.view',
                        children: [{ title: 'Import', routeName: 'imports.students.create', icon, permission: 'students.add' }],
                    },
                ],
            },
        ];
        const result = filterNav(groups, ['students.view']);
        expect(result).toHaveLength(1);
        const item = result[0].items[0];
        expect(item.title).toBe('Students');
        expect(item.children ?? []).toHaveLength(0);
    });

    it('drops a parent item that has no routeName and whose children are all filtered out', () => {
        const groups: AppNavGroup[] = [
            {
                title: 'G',
                items: [
                    {
                        title: 'People',
                        routeName: undefined as unknown as string,
                        icon,
                        children: [{ title: 'Staff', routeName: 'staff.index', icon, permission: 'staff.view' }],
                    },
                ],
            },
        ];
        expect(filterNav(groups, [])).toHaveLength(0);
    });

    it('keeps a parent item with no routeName when at least one child passes', () => {
        const groups: AppNavGroup[] = [
            {
                title: 'G',
                items: [
                    {
                        title: 'People',
                        routeName: undefined as unknown as string,
                        icon,
                        children: [
                            { title: 'Staff', routeName: 'staff.index', icon, permission: 'staff.view' },
                            { title: 'Students', routeName: 'students.index', icon, permission: 'students.view' },
                        ],
                    },
                ],
            },
        ];
        const result = filterNav(groups, ['staff.view']);
        expect(result).toHaveLength(1);
        expect(result[0].items[0].children).toHaveLength(1);
        expect(result[0].items[0].children![0].title).toBe('Staff');
    });
});

describe('filterNav with a list of permissions', () => {
    const groups = [{ title: 'People', items: [{ title: 'Staff', routeName: 'staff.index', icon: null as never, permission: ['a', 'b'] }] }];

    it('keeps the item when any one is held', () => {
        expect(filterNav(groups, ['b'])).toHaveLength(1);
    });

    it('drops the item when none is held', () => {
        expect(filterNav(groups, ['c'])).toHaveLength(0);
    });
});
