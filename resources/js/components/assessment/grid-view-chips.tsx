import { QuickChips } from '@/components/quick-chips';
import { type GridView } from '@/lib/grid-progress';

interface Props {
    view: GridView;
    onChange: (view: GridView) => void;
    counts: { all: number; missing: number; complete: number };
    /** What is missing, e.g. "Missing marks" or "Missing ratings". */
    missingLabel: string;
}

/** Quick chips over a data-entry grid: everyone, who still has gaps, who is complete. */
export function GridViewChips({ view, onChange, counts, missingLabel }: Props) {
    return (
        <QuickChips
            label="Show students"
            value={view}
            onChange={(k) => onChange(k as GridView)}
            chips={[
                { key: 'all', label: 'All students', count: counts.all },
                { key: 'missing', label: missingLabel, count: counts.missing },
                { key: 'complete', label: 'Complete', count: counts.complete },
            ]}
        />
    );
}
