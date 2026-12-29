import { describe, expect, it } from 'vitest';
import { personPhotoAlt, personPhotoSrc, personPhotoUrl } from './person-photo';

describe('person photo', () => {
    it('points students and staff at their authorized photo routes', () => {
        expect(personPhotoUrl({ kind: 'student', id: 7, has: true })).toBe('/students/7/photo');
        expect(personPhotoUrl({ kind: 'staff', id: 3, has: true })).toBe('/staff/3/photo');
    });

    it('asks for an image only when the person has a photo', () => {
        expect(personPhotoSrc({ kind: 'student', id: 7, has: true })).toBe('/students/7/photo');
        expect(personPhotoSrc({ kind: 'student', id: 7, has: false })).toBeNull();
        expect(personPhotoSrc(undefined)).toBeNull();
    });

    it('uses an empty alt next to a printed name and the name when alone', () => {
        expect(personPhotoAlt('Zola Mushi', true)).toBe('');
        expect(personPhotoAlt('Zola Mushi', false)).toBe('Zola Mushi');
    });
});
