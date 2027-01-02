import { describe, expect, it } from 'vitest';
import { flagBlockers, flagRefusal, holdersBlock, holdersText, LEVEL_CHOICES, roleLevel } from './role-levels';

const lists = { pinned: ['roles.manage'], adminFloor: ['sms.center'], sensitive: ['accounts.manage'], superAdminOnly: ['staff.manage'] };

describe('roleLevel', () => {
    it.each([
        [100, 'Owner'],
        [90, 'Admin'],
        [70, 'Head'],
        [50, 'Deputy'],
        [30, 'Leader'],
        [10, 'Staff'],
        [0, 'Parent'],
    ])('rank %i is %s', (rank, label) => expect(roleLevel(rank).label).toBe(label));

    it('puts in-between ranks on the level below', () => {
        expect(roleLevel(89).label).toBe('Head');
        expect(roleLevel(29).label).toBe('Staff');
    });
});

describe('flagBlockers', () => {
    it('finds pinned, admin-only, sensitive and staff-management permissions', () => {
        expect(flagBlockers(['students.view', 'roles.manage', 'sms.center', 'accounts.manage', 'staff.manage'], lists)).toEqual([
            'roles.manage',
            'sms.center',
            'accounts.manage',
            'staff.manage',
        ]);
    });
    it('finds nothing in a harmless set', () => expect(flagBlockers(['students.view', 'planning.view'], lists)).toEqual([]));
});

describe('flagRefusal', () => {
    const label = (k: string) => k.toUpperCase();
    it('is null with no blockers', () => expect(flagRefusal([], label)).toBeNull());
    it('names up to three and counts the rest', () => {
        expect(flagRefusal(['a', 'b'], label)).toBe('This role holds A, B that managers may not hand out, so it cannot be flagged.');
        expect(flagRefusal(['a', 'b', 'c'], label)).toBe('This role holds A, B, C that managers may not hand out, so it cannot be flagged.');
        expect(flagRefusal(['a', 'b', 'c', 'd'], label)).toBe(
            'This role holds A, B, C and 1 more that managers may not hand out, so it cannot be flagged.',
        );
        expect(flagRefusal(['a', 'b', 'c', 'd', 'e'], label)).toBe(
            'This role holds A, B, C and 2 more that managers may not hand out, so it cannot be flagged.',
        );
    });
});

describe('holders text', () => {
    it('blocks a delete in plain words', () => {
        expect(holdersBlock(0)).toBeNull();
        expect(holdersBlock(1)).toBe('1 person holds this role. Move them first.');
        expect(holdersBlock(3)).toBe('3 people hold this role. Move them first.');
    });
    it('shows a dash when the viewer may not see the count', () => {
        expect(holdersText(null)).toBe('—');
        expect(holdersText(1)).toBe('1 person');
        expect(holdersText(0)).toBe('0 people');
    });
});

describe('LEVEL_CHOICES', () => {
    it('offers exactly Staff and Leader and says a leader adds no access', () => {
        expect(LEVEL_CHOICES.map((c) => c.value)).toEqual(['staff', 'leader']);
        expect(LEVEL_CHOICES[1].hint).toContain('never gives access');
    });
});
