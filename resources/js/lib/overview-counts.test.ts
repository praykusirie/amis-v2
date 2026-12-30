import { describe, expect, it } from 'vitest';
import { countOf, overviewFigure } from './overview-counts';

const classes = [
    { teacher_assignments_count: 3 },
    { teacher_assignments_count: 0 },
    {},
    { teacher_assignments_count: 5 },
    { teacher_assignments_count: 1 },
];

describe('countOf', () => {
    it('reads the field and shows 0 when the server sent none', () => {
        expect(countOf({ teacher_assignments_count: 4 }, 'teacher_assignments_count')).toBe(4);
        expect(countOf({}, 'teacher_assignments_count')).toBe(0);
    });

    it('reads only the asked field', () => {
        expect(countOf({ class_staff_count: 9 }, 'teacher_assignments_count')).toBe(0);
    });
});

describe('overviewFigure', () => {
    it('counts classes with nothing, treating a missing count as nothing', () => {
        expect(overviewFigure(classes, 'teacher_assignments_count', 'none')).toBe(2);
    });

    it('adds the counts up', () => {
        expect(overviewFigure(classes, 'teacher_assignments_count', 'total')).toBe(9);
    });

    it('is 0 for an empty list', () => {
        expect(overviewFigure([], 'teacher_assignments_count', 'none')).toBe(0);
        expect(overviewFigure([], 'teacher_assignments_count', 'total')).toBe(0);
    });
});
