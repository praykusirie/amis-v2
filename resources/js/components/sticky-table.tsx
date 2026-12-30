import { Table, TableHeader } from '@/components/ui/table';
import { useTableFits } from '@/hooks/use-table-fits';
import { tableBoxClass, tableHeaderStickyClass } from '@/lib/table-fit';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

interface Props {
    /** Read by screen readers only. */
    caption?: string;
    /** The header row(s): `<TableRow><TableHead>…</TableHead></TableRow>`. */
    header: ReactNode;
    /** The body: `<TableBody>…</TableBody>`. */
    children: ReactNode;
    /** Extra classes for the white box around the table (for example `hidden md:block` or a smaller radius). */
    className?: string;
}

/**
 * A plain table whose column names stay in view while scrolling, like the lists: when the columns fit, the page scrolls and the
 * header sticks under the top bar; when they do not, the table scrolls in its own box with the header stuck to its top.
 */
export function StickyTable({ caption, header, children, className }: Props) {
    const [boxRef, fits] = useTableFits();

    return (
        <div ref={boxRef} className={cn('bg-card rounded-xl border', tableBoxClass(fits), className)}>
            <Table containerClassName="overflow-visible">
                {caption && <caption className="sr-only">{caption}</caption>}
                <TableHeader className={cn('bg-card shadow-[0_1px_0_var(--border)]', tableHeaderStickyClass(fits))}>{header}</TableHeader>
                {children}
            </Table>
        </div>
    );
}
