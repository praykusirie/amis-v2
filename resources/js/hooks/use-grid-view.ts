import { completion, pickStudents, type GridView } from '@/lib/grid-progress';
import { useState } from 'react';

type StoredCells = Record<string, { stored: number | null }>;

/** Which students a data-entry grid shows: everyone, those with something missing, or the complete ones. */
export function useGridView(cells: StoredCells, studentIds: number[], columnIds: number[]) {
    const [view, setView] = useState<GridView>('all');
    const [ids, setIds] = useState<Set<number> | null>(null);

    const select = (next: GridView) => {
        setView(next);
        setIds(pickStudents(cells, studentIds, columnIds, next));
    };
    const complete = studentIds.filter((id) => {
        const c = completion(cells, id, columnIds);

        return c.filled === c.total;
    }).length;

    return {
        view,
        select,
        shows: (id: number) => ids === null || ids.has(id),
        counts: { all: studentIds.length, missing: studentIds.length - complete, complete },
    };
}
