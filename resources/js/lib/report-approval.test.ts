import { type PupilCardState } from '@/types/report-cards';
import { describe, expect, it } from 'vitest';
import { approvalMessage, approvalWhy, CARD_PILL, hasRemaining, reasonProblem } from './report-approval';

const pupils = (...states: PupilCardState[]) => states.map((state) => ({ state }));

describe('card pills', () => {
    it('has a plain text label for every state a pupil can be in', () => {
        const states: PupilCardState[] = ['none', 'generating', 'ready', 'draft', 'approved', 'published', 'reapproval', 'failed'];
        for (const s of states) expect(CARD_PILL[s].label.length).toBeGreaterThan(2);
        expect(['ready', 'draft', 'approved', 'published', 'reapproval', 'failed'].map((s) => CARD_PILL[s as PupilCardState].label)).toEqual([
            'Ready',
            'Draft',
            'Approved',
            'Published',
            'Needs re-approval',
            'Failed',
        ]);
    });

    it('never gives two states the same wording', () => {
        const labels = Object.values(CARD_PILL).map((p) => p.label);
        expect(new Set(labels).size).toBe(labels.length);
    });
});

describe('why a button is off', () => {
    const open = { term_open: true };

    it('says the term is closed before anything else', () => {
        expect(approvalWhy('approve', { term_open: false, pupils: pupils('ready') })).toMatch(/not open for this term/);
    });

    it('turns approve on for a ready or re-approval card, and off otherwise', () => {
        expect(approvalWhy('approve', { ...open, pupils: pupils('ready') })).toBeNull();
        expect(approvalWhy('approve', { ...open, pupils: pupils('reapproval') })).toBeNull();
        expect(approvalWhy('approve', { ...open, pupils: pupils('draft', 'failed', 'none') })).toMatch(/No card is ready to approve/);
    });

    it('publish and withdraw need an approved card; unpublish needs a published one', () => {
        expect(approvalWhy('publish', { ...open, pupils: pupils('approved') })).toBeNull();
        expect(approvalWhy('withdraw', { ...open, pupils: pupils('approved') })).toBeNull();
        expect(approvalWhy('publish', { ...open, pupils: pupils('published') })).toMatch(/No approved card/);
        expect(approvalWhy('unpublish', { ...open, pupils: pupils('published') })).toBeNull();
        expect(approvalWhy('unpublish', { ...open, pupils: pupils('approved') })).toMatch(/No published card/);
    });

    it('gives a reason for an empty class', () => {
        for (const k of ['approve', 'publish', 'unpublish', 'withdraw'] as const) expect(approvalWhy(k, { ...open, pupils: [] })).not.toBeNull();
    });
});

describe('the remaining message after a 20 second approve', () => {
    it('says how many are left and to press Approve again', () => {
        expect(approvalMessage({ approved: 12, remaining: 18, skipped: {} })).toBe('Approved 12, 18 remaining, press Approve again.');
        expect(hasRemaining({ approved: 12, remaining: 18, skipped: {} })).toBe(true);
    });

    it('is a plain finish when nothing remains, and counts skipped pupils', () => {
        expect(approvalMessage({ approved: 5, remaining: 0, skipped: { no_comment: 2, not_ready: 1 } })).toBe('Approved 5, 3 skipped.');
        expect(hasRemaining({ approved: 5, remaining: 0, skipped: {} })).toBe(false);
    });

    it('reads publish and reverse results, and nothing when nothing was flashed', () => {
        expect(approvalMessage({ published: 4, skipped: {} })).toBe('Published 4.');
        expect(approvalMessage({ changed: 2, skipped: 1 })).toBe('Changed 2, 1 skipped.');
        expect(approvalMessage(null)).toBeNull();
    });
});

describe('the reason for unpublish and withdraw', () => {
    it('refuses empty and short text and says how many characters are missing', () => {
        expect(reasonProblem('')).toMatch(/at least 10 characters/);
        expect(reasonProblem('  short  ')).toBe('Write 5 more characters (at least 10).');
        expect(reasonProblem('123456789')).toBe('Write 1 more character (at least 10).');
    });

    it('accepts 10 characters and ignores spaces around them', () => {
        expect(reasonProblem('1234567890')).toBeNull();
        expect(reasonProblem('  Wrong term chosen  ')).toBeNull();
        expect(reasonProblem('         x')).not.toBeNull();
    });
});
