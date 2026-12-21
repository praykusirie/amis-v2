/** True when content is not wider than its box (1 px tolerance for sub-pixel rounding). */
export function fitsWidth(scrollWidth: number, clientWidth: number): boolean {
    return scrollWidth <= clientWidth + 1;
}
