import { describe, expect, it } from 'vitest';
import { arrowTarget, pillsFor, shortLabel } from './rating-pills';

const opt = (id: number, label: string) => ({ id, label });

// Stored exactly as the seeder stores them: Skill-4 highest first, CPA and Skill-3 lowest first.
const cpa = [opt(11, 'Needs Improvement'), opt(12, 'Developing'), opt(13, 'Proficient')];
const skill3 = [opt(21, 'Emerging'), opt(22, 'Developing'), opt(23, 'Secure')];
const skill4 = [opt(31, 'Exceeding Expectations'), opt(32, 'Meeting Expectations'), opt(33, 'Developing'), opt(34, 'Emerging')];

describe('pillsFor', () => {
    it('shows CPA lowest to highest and keeps each pill on its own stored id', () => {
        const pills = pillsFor(cpa);
        expect(pills.map((p) => [p.short, p.option.id])).toEqual([
            ['NI', 11],
            ['Dev', 12],
            ['Pro', 13],
        ]);
    });

    it('shows Skill-4 lowest to highest although it is stored highest first, without changing any id', () => {
        const pills = pillsFor(skill4);
        expect(pills.map((p) => [p.short, p.option.id])).toEqual([
            ['Em', 34],
            ['Dev', 33],
            ['Meet', 32],
            ['Exc', 31],
        ]);
        // The input list is not reordered or edited.
        expect(skill4.map((o) => o.id)).toEqual([31, 32, 33, 34]);
    });

    it('shows Skill-3 as Em, Dev, Sec', () => {
        expect(pillsFor(skill3).map((p) => [p.short, p.option.id])).toEqual([
            ['Em', 21],
            ['Dev', 22],
            ['Sec', 23],
        ]);
    });

    it('marks only the lowest level and gives each level its meaning', () => {
        const pills = pillsFor(skill4);
        expect(pills.map((p) => p.lowest)).toEqual([true, false, false, false]);
        expect(pills.map((p) => p.tone)).toEqual(['low', 'mid', 'meet', 'high']);
        expect(pillsFor(cpa).map((p) => p.tone)).toEqual(['low', 'mid', 'high']);
    });

    it('keeps the server order when a level name is not known', () => {
        const custom = [opt(1, 'Beginning'), opt(2, 'Developing'), opt(3, 'Mastered')];
        const pills = pillsFor(custom);
        expect(pills.map((p) => p.option.id)).toEqual([1, 2, 3]);
        expect(pills.every((p) => !p.lowest)).toBe(true);
    });

    it('returns no pills for an empty scale', () => {
        expect(pillsFor([])).toEqual([]);
    });
});

describe('shortLabel', () => {
    it('uses the Apps Script short names', () => {
        expect(
            ['Needs Improvement', 'Emerging', 'Developing', 'Proficient', 'Secure', 'Meeting Expectations', 'Exceeding Expectations'].map(shortLabel),
        ).toEqual(['NI', 'Em', 'Dev', 'Pro', 'Sec', 'Meet', 'Exc']);
    });

    it('cuts an unknown name to its first word, six letters at most', () => {
        expect(shortLabel('Outstanding work')).toBe('Outsta');
    });
});

describe('arrowTarget', () => {
    it('moves along the pills and stops at the ends', () => {
        expect(arrowTarget('ArrowRight', 0, 3)).toBe(1);
        expect(arrowTarget('ArrowRight', 2, 3)).toBe(2);
        expect(arrowTarget('ArrowLeft', 1, 3)).toBe(0);
        expect(arrowTarget('ArrowLeft', 0, 3)).toBe(0);
        expect(arrowTarget('Home', 2, 3)).toBe(0);
        expect(arrowTarget('End', 0, 3)).toBe(2);
    });

    it('ignores other keys so Tab and typing behave as before', () => {
        expect(arrowTarget('Tab', 1, 3)).toBeNull();
        expect(arrowTarget('a', 1, 3)).toBeNull();
    });
});
