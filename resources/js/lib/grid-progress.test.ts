import { describe, expect, it } from 'vitest';
import { completion, pickStudents } from './grid-progress';

const cells = {
    '1:10': { stored: 5 },
    '1:11': { stored: 7 },
    '2:10': { stored: 4 },
    '2:11': { stored: null },
    '3:10': { stored: null },
    '3:11': { stored: null },
};

describe('grid progress', () => {
    it('counts the filled cells of one student', () => {
        expect(completion(cells, 1, [10, 11])).toEqual({ filled: 2, total: 2 });
        expect(completion(cells, 2, [10, 11])).toEqual({ filled: 1, total: 2 });
        expect(completion(cells, 3, [10, 11])).toEqual({ filled: 0, total: 2 });
    });

    it('picks students for a chip, and nothing for "all"', () => {
        expect(pickStudents(cells, [1, 2, 3], [10, 11], 'all')).toBeNull();
        expect([...(pickStudents(cells, [1, 2, 3], [10, 11], 'missing') ?? [])]).toEqual([2, 3]);
        expect([...(pickStudents(cells, [1, 2, 3], [10, 11], 'complete') ?? [])]).toEqual([1]);
    });
});
