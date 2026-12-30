/** True when content is not wider than its box (1 px tolerance for sub-pixel rounding). */
export function fitsWidth(scrollWidth: number, clientWidth: number): boolean {
    return scrollWidth <= clientWidth + 1;
}

/**
 * How a table box and its header row behave, so the column names stay in view while scrolling.
 * Fits: the page scrolls and the header sticks under the top bar (a scrolling box would break that).
 * Too wide: the box scrolls on its own, both ways, and the header sticks to the top of the box.
 */
export function tableBoxClass(fits: boolean): string {
    return fits ? 'overflow-clip' : 'max-h-[calc(100vh-10rem)] overflow-auto';
}

export function tableHeaderStickyClass(fits: boolean): string {
    return fits ? 'sticky top-16 z-10' : 'sticky top-0 z-10';
}
