import { describe, expect, it } from 'vitest';
import { buildPairs, filterOptions, subjectsForClasses, toggleGroup, toggleId } from './multi-select';

const classes = [
    { id: 1, label: 'Year 7 A', section_id: 10 },
    { id: 2, label: 'Year 7 B', section_id: 10 },
    { id: 3, label: 'Year 9 A', section_id: 10 },
    { id: 4, label: 'Year 9 B', section_id: 10 },
    { id: 5, label: 'Year 3 A', section_id: 20 },
    { id: 6, label: 'Year 3 B', section_id: 20 },
];
const subjects = [
    { id: 100, label: 'Mathematics', section_id: 10 },
    { id: 101, label: 'ICT', section_id: 10 },
    { id: 200, label: 'Science', section_id: 20 },
];

describe('toggleId', () => {
    it('adds a missing id and removes a present one', () => {
        expect(toggleId([1, 2], 3)).toEqual([1, 2, 3]);
        expect(toggleId([1, 2, 3], 2)).toEqual([1, 3]);
    });
});

describe('toggleGroup', () => {
    it('selects every id of the group when some are missing, and clears them when all are in', () => {
        expect(toggleGroup([1], [1, 2, 3])).toEqual([1, 2, 3]);
        expect(toggleGroup([1, 2, 3, 9], [1, 2, 3])).toEqual([9]);
    });
});

describe('filterOptions', () => {
    it('matches by label, ignoring case and spaces at the ends', () => {
        expect(filterOptions(classes, '  year 9 ').map((c) => c.id)).toEqual([3, 4]);
        expect(filterOptions(classes, '')).toHaveLength(6);
    });
});

describe('buildPairs', () => {
    it("builds the owner's secondary case: Maths in 7A+7B and ICT in 9A+9B, and never mixes the blocks", () => {
        const r = buildPairs(
            [
                { classIds: [1, 2], subjectIds: [100] },
                { classIds: [3, 4], subjectIds: [101] },
            ],
            classes,
            subjects,
            new Set(),
        );
        expect(r.pairs.map((p) => `${p.class_id}:${p.subject_id}`)).toEqual(['1:100', '2:100', '3:101', '4:101']);
        expect(r.newCount).toBe(4);
        expect(r.sectionCount).toBe(1);
    });

    it('does not pair a subject with a class of another section and counts what it left out', () => {
        const r = buildPairs([{ classIds: [1, 5], subjectIds: [100] }], classes, subjects, new Set());
        expect(r.pairs.map((p) => `${p.class_id}:${p.subject_id}`)).toEqual(['1:100']);
        expect(r.leftOut).toBe(1);
    });

    it('works for a teacher of both sides in one save', () => {
        const r = buildPairs(
            [
                { classIds: [1, 2], subjectIds: [100] },
                { classIds: [5, 6], subjectIds: [200] },
            ],
            classes,
            subjects,
            new Set(),
        );
        expect(r.newCount).toBe(4);
        expect(r.sectionCount).toBe(2);
    });

    it('shows each pair once even when two groups repeat it', () => {
        const r = buildPairs(
            [
                { classIds: [1, 2], subjectIds: [100] },
                { classIds: [2, 3], subjectIds: [100] },
            ],
            classes,
            subjects,
            new Set(),
        );
        expect(r.pairs.map((p) => `${p.class_id}:${p.subject_id}`)).toEqual(['1:100', '2:100', '3:100']);
    });

    it('marks pairs that already exist and does not count them as new', () => {
        const r = buildPairs([{ classIds: [1, 2], subjectIds: [100] }], classes, subjects, new Set(['1:100']));
        expect(r.pairs.find((p) => p.class_id === 1)?.exists).toBe(true);
        expect(r.pairs.find((p) => p.class_id === 2)?.exists).toBe(false);
        expect(r.newCount).toBe(1);
        expect(r.existingCount).toBe(1);
    });

    it('ignores empty groups', () => {
        const r = buildPairs(
            [
                { classIds: [], subjectIds: [100] },
                { classIds: [1], subjectIds: [] },
            ],
            classes,
            subjects,
            new Set(),
        );
        expect(r.pairs).toEqual([]);
        expect(r.newCount).toBe(0);
    });

    it('drops a removed pair from the result', () => {
        const r = buildPairs([{ classIds: [1, 2], subjectIds: [100] }], classes, subjects, new Set(), new Set(['2:100']));
        expect(r.pairs.map((p) => `${p.class_id}:${p.subject_id}`)).toEqual(['1:100']);
    });
});

describe('subjectsForClasses', () => {
    it('offers every subject until a class is chosen', () => {
        expect(subjectsForClasses(subjects, [], classes)).toHaveLength(3);
    });

    it('offers only the subjects of the sections of the chosen classes', () => {
        expect(subjectsForClasses(subjects, [1, 2], classes).map((s) => s.id)).toEqual([100, 101]);
        expect(subjectsForClasses(subjects, [5], classes).map((s) => s.id)).toEqual([200]);
    });

    it('offers the subjects of both sections when the classes span both', () => {
        expect(subjectsForClasses(subjects, [1, 5], classes)).toHaveLength(3);
    });
});
