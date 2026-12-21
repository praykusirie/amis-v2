import { describe, expect, it } from 'vitest';
import { badgeFor } from './source-badge';

describe('badgeFor', () => {
    it('shows no badge before the data source is known', () => {
        expect(badgeFor(null)).toBeNull();
    });

    it('shows frozen and live only', () => {
        expect(badgeFor('frozen')).toBe('frozen');
        expect(badgeFor('live')).toBe('live');
    });
});
