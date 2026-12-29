import { StatusPill } from '@/components/status-pill';

/** Shown on a pupil row whose report card is approved: the row's inputs are off, the rest of the grid is unchanged. */
export function LockedChip() {
    return <StatusPill variant="inactive">Locked: card approved</StatusPill>;
}
