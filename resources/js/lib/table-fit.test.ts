import { describe, expect, it } from 'vitest';
import { fitsWidth, tableBoxClass, tableHeaderStickyClass } from './table-fit';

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

describe('tableBoxClass and tableHeaderStickyClass', () => {
    it('a table that fits lets the page scroll and sticks the header under the top bar', () => {
        expect(tableBoxClass(true)).toBe('overflow-clip');
        expect(tableHeaderStickyClass(true)).toContain('sticky');
        expect(tableHeaderStickyClass(true)).toContain('top-16');
    });

    it('a table that is too wide scrolls in its own box and sticks the header to the top of that box', () => {
        expect(tableBoxClass(false)).toContain('overflow-auto');
        expect(tableBoxClass(false)).toContain('max-h-');
        expect(tableHeaderStickyClass(false)).toContain('sticky');
        expect(tableHeaderStickyClass(false)).toContain('top-0');
        expect(tableHeaderStickyClass(false)).not.toContain('top-16');
    });

    it('both always keep the header above the rows', () => {
        expect(tableHeaderStickyClass(true)).toContain('z-10');
        expect(tableHeaderStickyClass(false)).toContain('z-10');
    });
});
