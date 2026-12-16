import { Button } from '@/components/ui/button';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

/** The one pagination control. Links already carry the query string, so filters and sort survive. */
export function PaginationBar({
    page,
    noun = 'results',
}: {
    page: Pick<Paginated<unknown>, 'from' | 'to' | 'total' | 'last_page' | 'current_page' | 'prev_page_url' | 'next_page_url'>;
    noun?: string;
}) {
    if (page.last_page <= 1) return null;
    return (
        <nav aria-label="Pagination" className="mt-4 flex items-center justify-between gap-3 text-sm">
            <span className="text-muted-foreground">
                {page.from}–{page.to} of {page.total} {noun}
            </span>
            <div className="flex items-center gap-2">
                <span className="text-muted-foreground hidden sm:inline">
                    Page {page.current_page} of {page.last_page}
                </span>
                <Button variant="outline" size="sm" className="max-md:h-11" asChild={!!page.prev_page_url} disabled={!page.prev_page_url}>
                    {page.prev_page_url ? (
                        <Link href={page.prev_page_url} preserveState preserveScroll>
                            Previous
                        </Link>
                    ) : (
                        <span>Previous</span>
                    )}
                </Button>
                <Button variant="outline" size="sm" className="max-md:h-11" asChild={!!page.next_page_url} disabled={!page.next_page_url}>
                    {page.next_page_url ? (
                        <Link href={page.next_page_url} preserveState preserveScroll>
                            Next
                        </Link>
                    ) : (
                        <span>Next</span>
                    )}
                </Button>
            </div>
        </nav>
    );
}
