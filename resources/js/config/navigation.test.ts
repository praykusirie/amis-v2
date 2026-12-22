import { filterNav } from '@/lib/filter-nav';
import { describe, expect, it } from 'vitest';
import { navigation } from './navigation';

const visible = (abilities: string[]) => filterNav(navigation, abilities).flatMap((g) => g.items.map((i) => i.routeName));

describe('attendance navigation', () => {
    it('shows reception (attendance.daily.view only) the attendance reports and the term totals', () => {
        const routes = visible(['attendance.daily.view']);
        expect(routes).toContain('reports.attendance');
        expect(routes).toContain('attendance.term-totals.index');
        expect(routes).not.toContain('reports.results');
    });

    it('keeps the attendance reports for someone who only has results.save', () => {
        expect(visible(['results.save'])).toContain('reports.attendance');
    });

    it('hides both from someone with neither', () => {
        const routes = visible(['students.view']);
        expect(routes).not.toContain('reports.attendance');
        expect(routes).not.toContain('attendance.term-totals.index');
    });
});
