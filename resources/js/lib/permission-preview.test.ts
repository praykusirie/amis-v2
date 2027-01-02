import { describe, expect, it } from 'vitest';
import { previewChange, previewReset, resetSentence, serverRefusal } from './permission-preview';

const refusals = {
    grant: { 'a.b': 'Only an admin may give sensitive permissions.' },
    revoke: { 'c.d': 'Permissions cannot be taken away from a super admin.' },
};

describe('serverRefusal', () => {
    it('returns the server text for the matching action only', () => {
        expect(serverRefusal(refusals, 'grant', 'a.b')).toBe('Only an admin may give sensitive permissions.');
        expect(serverRefusal(refusals, 'revoke', 'a.b')).toBeNull();
        expect(serverRefusal(refusals, 'revoke', 'c.d')).toBe('Permissions cannot be taken away from a super admin.');
    });
    it('is null when the server sent nothing', () => {
        expect(serverRefusal(undefined, 'grant', 'a.b')).toBeNull();
        expect(serverRefusal(refusals, 'grant', 'zzz')).toBeNull();
    });
});

describe('previewChange', () => {
    it('says what a grant and a revoke do', () => {
        expect(previewChange('Asha', 'grant', 'Approve leave')).toBe('After this change Asha will be able to: Approve leave.');
        expect(previewChange('Asha', 'revoke', 'Approve leave')).toBe('After this change Asha will no longer be able to: Approve leave.');
    });
});

describe('previewReset', () => {
    const labels = { a: 'Zebra', b: 'Apple', c: 'Mango', d: 'Other' };
    const sources = { a: 'extra_grant', b: 'extra_grant', c: 'revoked', d: 'role_default', e: 'none' } as const;

    it('splits extra grants (lost) from revokes (regained), sorted by label', () => {
        expect(previewReset(labels, sources)).toEqual({ losing: ['Apple', 'Zebra'], regaining: ['Mango'] });
    });
    it('ignores role defaults and permissions not held', () => {
        expect(previewReset(labels, { d: 'role_default', e: 'none' })).toEqual({ losing: [], regaining: [] });
    });
    it('falls back to the key when the catalog has no label', () => {
        expect(previewReset({}, { 'x.y': 'revoked' }).regaining).toEqual(['x.y']);
    });
});

describe('resetSentence', () => {
    it('joins what is lost and what comes back', () => {
        expect(resetSentence('Asha', { losing: ['Apple'], regaining: ['Mango'] })).toBe(
            'After this change Asha will no longer be able to: Apple, and will be able to again: Mango.',
        );
    });
    it('says plainly when nothing changes', () => {
        expect(resetSentence('Asha', { losing: [], regaining: [] })).toBe('No extra grants or revokes to remove, so nothing changes for Asha.');
    });
});
