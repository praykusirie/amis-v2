import { describe, expect, it } from 'vitest';
import { findPupils, JUMP_LIMIT } from './jump-to-pupil';

const pupils = [
    { id: 1, name: 'Amani Demobrook', admission_number: 'DEMO-0100' },
    { id: 2, name: 'Kassim Demobrook', admission_number: 'DEMO-0134' },
    { id: 3, name: 'Kassim Other', admission_number: 'DEMO-0201' },
    { id: 4, name: 'Latifa Demobrook', admission_number: 'DEMO-0135' },
];

describe('findPupils', () => {
    it('finds nothing until something is typed', () => {
        expect(findPupils(pupils, '')).toEqual([]);
        expect(findPupils(pupils, '   ')).toEqual([]);
    });

    it('matches any part of the name in any case', () => {
        expect(findPupils(pupils, 'kass').map((p) => p.id)).toEqual([2, 3]);
        expect(findPupils(pupils, 'LATIFA').map((p) => p.id)).toEqual([4]);
    });

    it('needs every typed word, so a longer search narrows the list', () => {
        expect(findPupils(pupils, 'kassim demob').map((p) => p.id)).toEqual([2]);
        expect(findPupils(pupils, 'kassim zzz')).toEqual([]);
    });

    it('also finds by admission number', () => {
        expect(findPupils(pupils, '0135').map((p) => p.id)).toEqual([4]);
    });

    it('keeps the class order and offers a few at most', () => {
        const many = Array.from({ length: 20 }, (_, i) => ({ id: i, name: `Pupil ${i}`, admission_number: `A-${i}` }));
        const found = findPupils(many, 'pupil');
        expect(found).toHaveLength(JUMP_LIMIT);
        expect(found.map((p) => p.id)).toEqual([0, 1, 2, 3, 4, 5]);
    });
});
