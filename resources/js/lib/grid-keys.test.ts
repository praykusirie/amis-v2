import { describe, expect, it } from 'vitest';
import { horizontalMove } from './grid-keys';

// value "75": length 2
describe('left and right arrows in the marks grid', () => {
    it('moves right only when the caret is at the end or the whole value is selected', () => {
        expect(horizontalMove('ArrowRight', 2, 2, 2, 1, 5)).toBe(2); // caret at the end
        expect(horizontalMove('ArrowRight', 0, 2, 2, 1, 5)).toBe(2); // whole value selected (after Tab)
        expect(horizontalMove('ArrowRight', 1, 1, 2, 1, 5)).toBeNull(); // caret in the middle: normal caret move
        expect(horizontalMove('ArrowRight', 0, 0, 2, 1, 5)).toBeNull(); // caret at the start of a filled cell
    });

    it('moves left only when the caret is at the start or the whole value is selected', () => {
        expect(horizontalMove('ArrowLeft', 0, 0, 2, 3, 5)).toBe(2);
        expect(horizontalMove('ArrowLeft', 0, 2, 2, 3, 5)).toBe(2);
        expect(horizontalMove('ArrowLeft', 1, 1, 2, 3, 5)).toBeNull();
        expect(horizontalMove('ArrowLeft', 2, 2, 2, 3, 5)).toBeNull();
    });

    it('an empty cell moves either way', () => {
        expect(horizontalMove('ArrowRight', 0, 0, 0, 0, 5)).toBe(1);
        expect(horizontalMove('ArrowLeft', 0, 0, 0, 4, 5)).toBe(3);
    });

    it('stops at the edges of the grid and ignores other keys', () => {
        expect(horizontalMove('ArrowLeft', 0, 0, 0, 0, 5)).toBeNull();
        expect(horizontalMove('ArrowRight', 2, 2, 2, 4, 5)).toBeNull();
        expect(horizontalMove('ArrowUp', 0, 0, 0, 2, 5)).toBeNull();
        expect(horizontalMove('Enter', 0, 0, 0, 2, 5)).toBeNull();
    });

    it('does not move while the user is selecting part of the text', () => {
        expect(horizontalMove('ArrowRight', 0, 1, 2, 1, 5)).toBeNull();
        expect(horizontalMove('ArrowLeft', 1, 2, 2, 3, 5)).toBeNull();
        expect(horizontalMove('ArrowLeft', 0, 1, 2, 3, 5)).toBeNull(); // first digit selected: Left collapses the selection, no jump
    });
});
