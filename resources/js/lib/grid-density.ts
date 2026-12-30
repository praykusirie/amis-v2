import { useCallback, useState } from 'react';

export type GridDensity = 'comfortable' | 'compact';

export const DENSITY_KEY = 'grid-density';

/** Comfortable is today's look and the default; only a saved "compact" turns the tighter rows on. */
export function parseDensity(value: string | null): GridDensity {
    return value === 'compact' ? 'compact' : 'comfortable';
}

function read(): GridDensity {
    try {
        return parseDensity(window.localStorage.getItem(DENSITY_KEY));
    } catch {
        return 'comfortable';
    }
}

/** The grid's row density, remembered on this device. Compact only applies from tablet width up. */
export function useGridDensity(): [GridDensity, (next: GridDensity) => void] {
    const [density, setDensity] = useState<GridDensity>(read);
    const choose = useCallback((next: GridDensity) => {
        setDensity(next);
        try {
            window.localStorage.setItem(DENSITY_KEY, next);
        } catch {
            // Private mode: the choice just lasts until the page is closed.
        }
    }, []);

    return [density, choose];
}
