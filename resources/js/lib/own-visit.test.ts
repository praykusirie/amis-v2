import { describe, expect, it } from 'vitest';
import { nextInFlight, skeletonVisible } from './own-visit';

describe('skeleton rule', () => {
    it('shows for a visit the page started itself', () => {
        expect(skeletonVisible(nextInFlight(0, 'start'))).toBe(true);
    });

    it('never shows for a visit to another page, because that visit never reaches this counter', () => {
        // The page only dispatches from its own router.get callbacks, so a sidebar click leaves the count at 0.
        expect(skeletonVisible(0)).toBe(false);
    });

    it('hides again when the visit finishes', () => {
        expect(skeletonVisible(nextInFlight(nextInFlight(0, 'start'), 'finish'))).toBe(false);
    });

    it('stays visible when a cancelled visit finishes after the replacement started', () => {
        let n = nextInFlight(0, 'start'); // first class change
        n = nextInFlight(n, 'start'); // second change cancels the first
        n = nextInFlight(n, 'finish'); // the cancelled one reports finish
        expect(skeletonVisible(n)).toBe(true);
        expect(skeletonVisible(nextInFlight(n, 'finish'))).toBe(false);
    });

    it('never goes below zero', () => {
        expect(nextInFlight(0, 'finish')).toBe(0);
    });
});
