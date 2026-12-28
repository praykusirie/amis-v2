import { type ReactNode } from 'react';

interface Props {
    /** Search, saved views, filters, columns, sort. */
    toolbar?: ReactNode;
    /** QuickChips row. */
    chips?: ReactNode;
    /** The table (DataTable with `flush`). */
    children: ReactNode;
    /** "Showing x of y" and page size. */
    footer?: ReactNode;
}

/** One white card holding the toolbar, quick chips, table and footer, so the list blends with the page. */
export function ListCard({ toolbar, chips, children, footer }: Props) {
    return (
        <div className="bg-card overflow-hidden rounded-xl border">
            {(toolbar || chips) && (
                <div className="space-y-3 p-4 sm:px-5">
                    {toolbar}
                    {chips}
                </div>
            )}
            {children}
            {footer && (
                <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-2 border-t px-5 py-3 text-sm">{footer}</div>
            )}
        </div>
    );
}
