import { describe, expect, it } from 'vitest';
import { canSearch, EMPTY_RESULTS, isSearchShortcut, totalHits, visibleGroups } from './global-search';

const hit = (id: number) => ({ id, name: `N${id}`, detail: 'd', href: `/x/${id}` });
const key = (k: string, extra: object = {}) => ({ key: k, metaKey: false, ctrlKey: false, target: { tagName: 'BODY' }, ...extra });

describe('global search helpers', () => {
    it('asks the server only from two characters', () => {
        expect(canSearch('a')).toBe(false);
        expect(canSearch('  a ')).toBe(false);
        expect(canSearch('ab')).toBe(true);
    });

    it('lists only groups with hits, students first', () => {
        const groups = visibleGroups({ students: [hit(1)], staff: [], classes: [hit(2), hit(3)] });
        expect(groups.map((g) => g.key)).toEqual(['students', 'classes']);
        expect(totalHits({ students: [hit(1)], staff: [], classes: [hit(2)] })).toBe(2);
        expect(visibleGroups(EMPTY_RESULTS)).toEqual([]);
    });

    it('opens with Ctrl or Cmd+K anywhere and with / only outside text fields', () => {
        expect(isSearchShortcut(key('k', { ctrlKey: true, target: { tagName: 'INPUT' } }))).toBe(true);
        expect(isSearchShortcut(key('K', { metaKey: true }))).toBe(true);
        expect(isSearchShortcut(key('/'))).toBe(true);
        expect(isSearchShortcut(key('/', { target: { tagName: 'INPUT' } }))).toBe(false);
        expect(isSearchShortcut(key('/', { target: { tagName: 'DIV', isContentEditable: true } }))).toBe(false);
        expect(isSearchShortcut(key('a'))).toBe(false);
    });
});
