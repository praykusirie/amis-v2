import { useEffect, useState } from 'react';

const TERMINAL = ['ready', 'failed', 'cancelled', 'completed'];

interface Status {
    status: string;
    totals: Record<string, number> | null;
}

/** Polls the existing status endpoint until the job reaches a terminal state. */
export function useImportStatus(url: string, initial: Status, onTerminal?: (s: Status) => void) {
    const [state, setState] = useState<Status>(initial);
    const [updated, setUpdated] = useState<Date | null>(null);

    useEffect(() => {
        if (TERMINAL.includes(state.status)) return;
        const id = setInterval(async () => {
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const next = (await res.json()) as Status;
                setState(next);
                setUpdated(new Date());
                if (TERMINAL.includes(next.status)) {
                    clearInterval(id);
                    onTerminal?.(next);
                }
            } catch {
                // transient network error: try again on the next tick
            }
        }, 2000);
        return () => clearInterval(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- restart only when the status changes
    }, [state.status, url]);

    return { ...state, updated, done: TERMINAL.includes(state.status) };
}
