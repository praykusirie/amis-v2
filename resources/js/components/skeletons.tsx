import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const pulse = 'motion-reduce:animate-none';

/** Rows shaped like the real columns. Initial load only; keep old rows on refetch. */
export function TableSkeleton({ columns, rows = 6, label = 'Loading' }: { columns: string[]; rows?: number; label?: string }) {
    return (
        <div aria-busy="true">
            <p role="status" className="sr-only">
                {label}
            </p>
            <div aria-hidden className="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {columns.map((c, i) => (
                                <TableHead key={i}>{c}</TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {Array.from({ length: rows }, (_, r) => (
                            <TableRow key={r}>
                                {columns.map((_c, i) => (
                                    <TableCell key={i}>
                                        <Skeleton className={`h-4 ${i === 0 ? 'w-40' : 'w-24'} ${pulse}`} />
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}

export function PageSkeleton({ label = 'Loading page' }: { label?: string }) {
    return (
        <div aria-busy="true" className="px-4 py-6 sm:px-6">
            <p role="status" className="sr-only">
                {label}
            </p>
            <div aria-hidden className="space-y-4">
                <Skeleton className={`h-8 w-56 ${pulse}`} />
                <Skeleton className={`h-4 w-80 max-w-full ${pulse}`} />
                <div className="grid gap-4 sm:grid-cols-3">
                    {[0, 1, 2].map((i) => (
                        <Skeleton key={i} className={`h-24 ${pulse}`} />
                    ))}
                </div>
                <Skeleton className={`h-64 ${pulse}`} />
            </div>
        </div>
    );
}
