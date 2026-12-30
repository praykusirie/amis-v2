/**
 * What a button looks like while it works. "pending" is the first moment: the button is already disabled and keeps
 * its normal look, so a very quick save never flashes. After BUSY_DELAY_MS it turns white and shows the crest.
 */
export type ButtonPhase = 'idle' | 'pending' | 'busy' | 'success';

export const BUSY_DELAY_MS = 300;

export function phaseFor({ loading, succeeded, delayElapsed }: { loading: boolean; succeeded: boolean; delayElapsed: boolean }): ButtonPhase {
    if (loading) return delayElapsed ? 'busy' : 'pending';
    return succeeded ? 'success' : 'idle';
}

/** A button works only when it is idle or just showed "Saved"; while saving a second click must do nothing. */
export function isClickable(phase: ButtonPhase): boolean {
    return phase === 'idle' || phase === 'success';
}

/** What a screen reader hears for each phase (empty = nothing to announce). */
export function liveMessage(phase: ButtonPhase, loadingText: string, successText: string): string {
    if (phase === 'busy' || phase === 'pending') return loadingText;
    if (phase === 'success') return successText;
    return '';
}
