import { navigation } from '@/config/navigation';
import { describe, expect, it } from 'vitest';
import { filterNav } from '../filter-nav';

const routes = (abilities: string[], guardian?: boolean) =>
    filterNav(navigation, abilities, guardian).flatMap((g) => g.items.map((i) => i.routeName));

describe('the parent menu entry', () => {
    it('shows for a guardian account only', () => {
        expect(routes([], true)).toContain('parent.report-cards.index');
        expect(routes([], false)).not.toContain('parent.report-cards.index');
        expect(routes(['reports.generate', 'staff.view'])).not.toContain('parent.report-cards.index');
    });
});
