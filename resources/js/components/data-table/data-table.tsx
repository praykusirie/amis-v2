import { EmptyState } from '@/components/empty-state';
import { PaginationBar } from '@/components/pagination-bar';
import { TableSkeleton } from '@/components/skeletons';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useTableFits } from '@/hooks/use-table-fits';
import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { createColumnHelper, tableFeatures, useTable, type RowData } from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';

const features = tableFeatures({});

export interface Column<T extends RowData> {
    id: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Server sort key. Omit for a non-sortable column. */
    sortKey?: string;
    align?: 'right';
}

export interface SortState {
    key?: string;
    dir?: 'asc' | 'desc';
}

interface Props<T extends RowData> {
    /** Accessible name (also the caption). */
    caption: string;
    columns: Column<T>[];
    /** undefined means "first load": skeleton rows matching the columns. */
    rows: T[] | undefined;
    getRowKey: (row: T) => string | number;
    sort?: SortState;
    onSort?: (key: string, dir: 'asc' | 'desc') => void;
    /** Trailing actions column (not sortable, not hideable). */
    actions?: (row: T) => ReactNode;
    /** Card shown below md instead of the table. */
    mobileCard: (row: T) => ReactNode;
    pagination?: Paginated<T>;
    noun?: string;
    /** True while a refetch is running: old rows stay, with a busy indicator. */
    busy?: boolean;
    empty: { title: string; description?: string; action?: ReactNode; onClearFilters?: () => void };
    /** Sits inside a ListCard: no own border or radius, tinted header row. */
    flush?: boolean;
}

export function DataTable<T extends RowData>({
    caption,
    columns,
    rows,
    getRowKey,
    sort,
    onSort,
    actions,
    mobileCard,
    pagination,
    noun,
    busy,
    empty,
    flush,
}: Props<T>) {
    const helper = useMemo(() => createColumnHelper<typeof features, T>(), []);
    const tableColumns = useMemo(
        () => helper.columns(columns.map((c) => helper.display({ id: c.id, header: c.header, cell: (ctx) => c.cell(ctx.row.original) }))),
        [helper, columns],
    );
    const data = useMemo(() => rows ?? [], [rows]);
    const table = useTable({ features, columns: tableColumns, data });
    const [wrapperRef, fits] = useTableFits();

    if (rows === undefined)
        return <TableSkeleton columns={[...columns.map((c) => c.header), ...(actions ? [''] : [])]} label={`Loading ${caption.toLowerCase()}`} />;
    if (rows.length === 0) return <EmptyState {...empty} />;

    const ariaSort = (c: Column<T>) =>
        !c.sortKey ? undefined : sort?.key === c.sortKey ? (sort?.dir === 'desc' ? 'descending' : 'ascending') : 'none';

    return (
        <div aria-busy={busy} className="relative">
            {busy && (
                <div
                    className="bg-primary/70 absolute inset-x-0 top-0 z-20 h-0.5 animate-pulse motion-reduce:animate-none"
                    role="status"
                    aria-label="Updating results"
                />
            )}
            <div className={cn('transition-opacity', busy && 'opacity-60')}>
                {/* Below md: cards. */}
                <ul className="space-y-3 md:hidden" aria-label={caption}>
                    {rows.map((row) => (
                        <li key={getRowKey(row)} className="bg-card rounded-xl border p-4">
                            {mobileCard(row)}
                            {actions && <div className="mt-3">{actions(row)}</div>}
                        </li>
                    ))}
                </ul>

                {/* The page scrolls, not the table. When the columns fit, the header sticks to the top (a scrolling wrapper would break sticky); when they do not, the wrapper scrolls sideways and the header scrolls with the page. */}
                <div
                    ref={wrapperRef}
                    className={cn('bg-card hidden md:block', flush ? 'border-t' : 'rounded-xl border', fits ? 'overflow-clip' : 'overflow-x-auto')}
                >
                    <Table containerClassName="overflow-visible">
                        <caption className="sr-only">{caption}</caption>
                        <TableHeader className={cn(flush ? 'bg-muted' : 'bg-card', 'shadow-[0_1px_0_var(--border)]', fits && 'sticky top-16 z-10')}>
                            {table.getHeaderGroups().map((group) => (
                                <TableRow key={group.id}>
                                    {group.headers.map((header, i) => {
                                        const c = columns[i];
                                        return (
                                            <TableHead
                                                key={header.id}
                                                aria-sort={ariaSort(c)}
                                                className={cn(
                                                    'text-muted-foreground text-xs font-medium tracking-wide uppercase',
                                                    c.align === 'right' && 'text-right',
                                                )}
                                            >
                                                {c.sortKey && onSort ? (
                                                    <button
                                                        type="button"
                                                        className="hover:text-foreground focus-visible:ring-ring inline-flex items-center gap-1 rounded-sm uppercase focus-visible:ring-2 focus-visible:outline-hidden"
                                                        onClick={() =>
                                                            onSort(c.sortKey!, sort?.key === c.sortKey && sort?.dir === 'asc' ? 'desc' : 'asc')
                                                        }
                                                    >
                                                        {c.header}
                                                        {sort?.key === c.sortKey ? (
                                                            sort?.dir === 'desc' ? (
                                                                <ArrowDown className="size-3.5" aria-hidden />
                                                            ) : (
                                                                <ArrowUp className="size-3.5" aria-hidden />
                                                            )
                                                        ) : (
                                                            <ChevronsUpDown className="size-3.5 opacity-50" aria-hidden />
                                                        )}
                                                        <span className="sr-only">, sort</span>
                                                    </button>
                                                ) : (
                                                    <table.FlexRender header={header} />
                                                )}
                                            </TableHead>
                                        );
                                    })}
                                    {actions && (
                                        <TableHead className="text-right">
                                            <span className="sr-only">Actions</span>
                                        </TableHead>
                                    )}
                                </TableRow>
                            ))}
                        </TableHeader>
                        <TableBody>
                            {table.getRowModel().rows.map((row) => (
                                <TableRow key={getRowKey(row.original)} className="hover:bg-muted/60">
                                    {row.getAllCells().map((cell, i) => (
                                        <TableCell key={cell.id} className={cn(columns[i].align === 'right' && 'text-right tabular-nums')}>
                                            {/* Called directly, not through FlexRender: a new cell function on every page render would be a new component type and remount the cell (avatar photos reload, one-time error flashes get used up). */}
                                            {columns[i].cell(row.original)}
                                        </TableCell>
                                    ))}
                                    {actions && <TableCell className="text-right">{actions(row.original)}</TableCell>}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
            {pagination && <PaginationBar page={pagination} noun={noun} />}
        </div>
    );
}
