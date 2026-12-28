import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { ListFilter } from 'lucide-react';
import { useState, type ReactNode } from 'react';

interface Props {
    /** The filter fields (selects). */
    children: ReactNode;
    /** How many filters are applied, shown on the button. */
    activeCount: number;
    /** "x of y match", from real counts. */
    matchText?: string;
    onReset: () => void;
    onApply: () => void;
}

/** "Filters" button opening a panel of fields with a match count, Reset and Apply. */
export function FilterPopover({ children, activeCount, matchText, onReset, onApply }: Props) {
    const [open, setOpen] = useState(false);
    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button variant="outline" className="max-md:h-11">
                    <ListFilter className="size-4" aria-hidden />
                    Filters
                    {activeCount > 0 && (
                        <span className="bg-primary text-primary-foreground rounded-full px-1.5 text-xs tabular-nums">{activeCount}</span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-80 space-y-4 p-4">
                {children}
                <div className="flex items-center justify-between gap-2 border-t pt-3">
                    <p className="text-muted-foreground text-sm" role="status">
                        {matchText}
                    </p>
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" onClick={onReset}>
                            Reset
                        </Button>
                        <Button
                            size="sm"
                            onClick={() => {
                                onApply();
                                setOpen(false);
                            }}
                        >
                            Apply
                        </Button>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}
