/**
 * Left and right arrows in the marks grid. A teacher must still be able to move the caret inside a number to
 * fix one digit, so an arrow jumps to the neighbouring cell only when the caret is already at that edge of the
 * text, or the whole value is selected (which is how a cell looks after Tab or a click-and-select), or the cell is empty.
 * Returns the column to move to, or null to let the browser move the caret as usual. Up, Down and Enter are not handled here.
 */
export function horizontalMove(
    key: string,
    selectionStart: number,
    selectionEnd: number,
    length: number,
    col: number,
    colCount: number,
): number | null {
    if (key !== 'ArrowLeft' && key !== 'ArrowRight') {
        return null;
    }
    const whole = selectionStart === 0 && selectionEnd === length;
    const caret = selectionStart === selectionEnd;
    if (!whole && !caret) {
        return null;
    }
    if (key === 'ArrowRight') {
        return (whole || selectionStart === length) && col + 1 < colCount ? col + 1 : null;
    }

    return (whole || selectionStart === 0) && col > 0 ? col - 1 : null;
}
