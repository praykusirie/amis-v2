/**
 * When a page may show its loading skeleton. Only a visit THIS page started counts: a click on another page
 * (sidebar link) must never swap the grid on screen for a skeleton. A count, not a flag, because Inertia cancels
 * the old visit when a new one starts, and the cancelled one finishes after the new one has started.
 */
export type VisitEvent = 'start' | 'finish';

export const nextInFlight = (inFlight: number, event: VisitEvent): number => Math.max(0, inFlight + (event === 'start' ? 1 : -1));

export const skeletonVisible = (ownVisitsInFlight: number): boolean => ownVisitsInFlight > 0;
