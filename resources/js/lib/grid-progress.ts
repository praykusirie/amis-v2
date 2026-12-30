/** A grid cell as far as progress goes: filled when something is stored, whatever the kind of grid. */
type StoredCells = Record<string, { stored: number | null }>;

export type GridView = 'all' | 'missing' | 'complete';

export function completion(cells: StoredCells, studentId: number, columnIds: number[]): { filled: number; total: number } {
    const filled = columnIds.filter((c) => cells[`${studentId}:${c}`]?.stored != null).length;

    return { filled, total: columnIds.length };
}

/** Calculated columns (parts, average, grade) mean something only when every mark of the row is in. */
export function isRowComplete(cells: StoredCells, studentId: number, columnIds: number[]): boolean {
    const { filled, total } = completion(cells, studentId, columnIds);

    return total > 0 && filled === total;
}

/**
 * The students a chip shows, decided when the chip is chosen. Null means everyone.
 * Fixing the list at that moment keeps a row from vanishing under the cursor while it is being filled in.
 */
export function pickStudents(cells: StoredCells, studentIds: number[], columnIds: number[], view: GridView): Set<number> | null {
    if (view === 'all') {
        return null;
    }
    const wanted = studentIds.filter((id) => {
        const { filled, total } = completion(cells, id, columnIds);

        return view === 'complete' ? filled === total : filled < total;
    });

    return new Set(wanted);
}
