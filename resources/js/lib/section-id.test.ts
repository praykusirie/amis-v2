import { describe, expect, it } from 'vitest';
import { sectionId, uniqueSectionIds } from './section-id';

describe('form section ids', () => {
    it('makes a safe anchor from a title', () => {
        expect(sectionId('Emergency contact')).toBe('section-emergency-contact');
        expect(sectionId('  Work details! ')).toBe('section-work-details');
    });

    it('keeps ids unique when two sections share a title', () => {
        expect(uniqueSectionIds(['Contact', 'Contact', 'Account'])).toEqual(['section-contact', 'section-contact-2', 'section-account']);
    });
});
