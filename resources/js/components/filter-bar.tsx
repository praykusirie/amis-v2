import { Button } from '@/components/ui/button';
import { type ReactNode } from 'react';

interface Props {
    children: ReactNode;
    hasActiveFilters: boolean;
    onClear: () => void;
    count: number;
    noun: string;
    nounPlural?: string;
}

/** Filter selects, "Clear filters" when active, and a polite result count. For lists without search; with search use Toolbar. */
export function FilterBar({ children, hasActiveFilters, onClear, count, noun, nounPlural = `${noun}s` }: Props) {
    return (
        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
            {children}
            {hasActiveFilters && (
                <Button variant="ghost" onClick={onClear} className="max-md:h-11">
                    Clear filters
                </Button>
            )}
            <p className="text-muted-foreground text-sm sm:ml-auto" role="status">
                {count} {count === 1 ? noun : nounPlural}
            </p>
        </div>
    );
}
