import { type AppNavGroup } from '@/lib/filter-nav';
import { LayoutGrid } from 'lucide-react';

/**
 * Single source of truth for navigation items.
 *
 * To add an item: add it here, then add its routeName to test_all_navigation_route_names_exist
 * in tests/Feature/AppShellTest.php so CI catches a missing route.
 *
 * Permission and section filtering is added in task 2.1.
 * Hiding a menu item is NOT security — every route is authorized server-side.
 */
export const navigation: AppNavGroup[] = [
    {
        title: 'Platform',
        items: [
            {
                title: 'Dashboard',
                routeName: 'dashboard',
                icon: LayoutGrid,
            },
        ],
    },
];
