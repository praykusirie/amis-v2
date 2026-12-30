import { BUSY_DELAY_MS, phaseFor, type ButtonPhase } from '@/lib/button-phase';
import { useEffect, useState } from 'react';

export function useButtonPhase(loading: boolean, succeeded: boolean): ButtonPhase {
    const [delayElapsed, setDelayElapsed] = useState(false);

    useEffect(() => {
        if (!loading) {
            setDelayElapsed(false);
            return;
        }
        const timer = setTimeout(() => setDelayElapsed(true), BUSY_DELAY_MS);
        return () => clearTimeout(timer);
    }, [loading]);

    return phaseFor({ loading, succeeded, delayElapsed });
}
