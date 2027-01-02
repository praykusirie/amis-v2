import { describe, expect, it } from 'vitest';
import { hasSectionChange, sectionChange, sectionsSentence, toggleSection } from './section-preview';

const options = [
    { id: 1, name: 'Primary' },
    { id: 2, name: 'Lower Secondary' },
    { id: 3, name: 'IGCSE' },
];

describe('sectionChange', () => {
    it('splits added from removed, in the listed order', () => {
        expect(sectionChange(options, [2], [3, 1])).toEqual({ added: [options[0], options[2]], removed: [options[1]] });
    });
    it('is empty when the draft equals what is held', () => {
        expect(hasSectionChange(sectionChange(options, [1, 3], [3, 1]))).toBe(false);
    });
});

describe('sectionsSentence', () => {
    it('says so when nothing changes', () => {
        expect(sectionsSentence('Asha', sectionChange(options, [1], [1]), [1])).toBe('Nothing changes for Asha.');
    });
    it('names what is added and what is removed', () => {
        expect(sectionsSentence('Asha', sectionChange(options, [2], [2, 3]), [2, 3])).toBe(
            'After this change Asha will start to see students, classes and marks in: IGCSE.',
        );
        expect(sectionsSentence('Asha', sectionChange(options, [1, 2], [2]), [2])).toBe(
            'After this change Asha will no longer see students, classes or marks in: Primary.',
        );
        expect(sectionsSentence('Asha', sectionChange(options, [1], [3]), [3])).toBe(
            'After this change Asha will start to see students, classes and marks in: IGCSE. Asha will no longer see students, classes or marks in: Primary.',
        );
    });
    it('says plainly when the person is left with no section', () => {
        expect(sectionsSentence('Asha', sectionChange(options, [1], []), [])).toBe(
            'After this change Asha will have no section and will see no students, classes or marks.',
        );
    });
});

describe('toggleSection', () => {
    it('adds and removes while keeping the listed order', () => {
        expect(toggleSection(options, [3], 1, true)).toEqual([1, 3]);
        expect(toggleSection(options, [1, 3], 1, false)).toEqual([3]);
    });
    it('leaves the draft alone for an unknown id', () => {
        expect(toggleSection(options, [1], 99, true)).toEqual([1]);
    });
});
