import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Search } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

interface Props {
    searchLabel: string;
    searchPlaceholder?: string;
    /** The committed value (from the URL). */
    searchValue: string;
    onSearch: (value: string) => void;
    /** Filter selects etc. */
    children?: ReactNode;
    hasActiveFilters: boolean;
    onClear: () => void;
    resultCount?: number;
    resultNoun?: string;
}

/** Debounced search (no Search button), filter slots, "Clear filters" when active, result count. */
export function Toolbar({
    searchLabel,
    searchPlaceholder,
    searchValue,
    onSearch,
    children,
    hasActiveFilters,
    onClear,
    resultCount,
    resultNoun = 'results',
}: Props) {
    const [text, setText] = useState(searchValue);
    const first = useRef(true);

    // Follow the URL (clear filters, back/forward).
    useEffect(() => setText(searchValue), [searchValue]);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        if (text === searchValue) return;
        const t = setTimeout(() => onSearch(text), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only react to typing
    }, [text]);

    return (
        <div className="mb-4 space-y-3">
            {/* Search and filters share one grid so rows wrap evenly; the selects fill their cell. */}
            <div className="grid gap-3 sm:grid-cols-[repeat(auto-fill,minmax(11rem,1fr))]">
                <div className="relative sm:col-span-2">
                    <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden />
                    <Input
                        type="search"
                        aria-label={searchLabel}
                        placeholder={searchPlaceholder ?? searchLabel}
                        value={text}
                        onChange={(e) => setText(e.target.value)}
                        className="pl-9"
                    />
                </div>
                {children}
            </div>
            {(hasActiveFilters || resultCount !== undefined) && (
                <div className="flex flex-wrap items-center gap-3">
                    {hasActiveFilters && (
                        <Button variant="ghost" onClick={onClear} className="max-md:h-11">
                            Clear filters
                        </Button>
                    )}
                    {resultCount !== undefined && (
                        <p className="text-muted-foreground ml-auto text-sm" role="status">
                            {resultCount} {resultNoun}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
