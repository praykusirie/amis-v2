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

describe('School Setup and Academics groups', () => {
    const groupTitles = (abilities: string[], denied: string[] = []) => filterNav(navigation, abilities, false, denied).map((g) => g.title);

    it('keeps Classes and Academic Years under Academics, not School Setup', () => {
        const academics = navigation.find((g) => g.title === 'Academics')?.items.map((i) => i.routeName) ?? [];
        const setup = navigation.find((g) => g.title === 'School Setup')?.items.map((i) => i.routeName) ?? [];
        expect(academics).toEqual(expect.arrayContaining(['classes.index', 'academic-years.index']));
        expect(setup).toEqual(['school-setup.index', 'school-setup.profile', 'sections.index', 'year-groups.index']);
    });

    it('drops the School Setup group for a head who is told to leave those entries out', () => {
        const abilities = ['sections.view', 'year_groups.view', 'classes.view', 'academic_years.view'];
        const denied = ['school-setup.index', 'school-setup.profile', 'sections.index', 'year-groups.index'];
        expect(groupTitles(abilities)).toContain('School Setup');
        expect(groupTitles(abilities, denied)).not.toContain('School Setup');
        expect(groupTitles(abilities, denied)).toContain('Academics');
    });
});
