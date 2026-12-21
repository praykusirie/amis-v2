import { describe, expect, it } from 'vitest';
import { fitsWidth } from './table-fit';

describe('fitsWidth', () => {
    it('fits when content is not wider than the box', () => {
        expect(fitsWidth(800, 800)).toBe(true);
        expect(fitsWidth(600, 800)).toBe(true);
    });

    it('tolerates one sub-pixel of rounding', () => {
        expect(fitsWidth(801, 800)).toBe(true);
    });

    it('does not fit when columns overflow the box', () => {
        expect(fitsWidth(1100, 800)).toBe(false);
    });
});
