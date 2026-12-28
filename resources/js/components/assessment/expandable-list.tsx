import { ChevronDown, ChevronUp } from 'lucide-react';
import { type ReactNode, useState } from 'react';

interface Props {
    items: ReactNode[];
    /** How many to show before "Show all". */
    limit?: number;
    label: string;
}

/** A short list that opens in place to show every item, so long scales do not stretch the table. */
export function ExpandableList({ items, limit = 3, label }: Props) {
    const [open, setOpen] = useState(false);
    const hidden = items.length - limit;
    const shown = open || hidden <= 0 ? items : items.slice(0, limit);

    return (
        <div className="space-y-1">
            <ul className="space-y-1 text-sm">
                {shown.map((item, i) => (
                    <li key={i}>{item}</li>
                ))}
            </ul>
            {hidden > 0 && (
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                    className="text-primary focus-visible:ring-ring inline-flex min-h-8 items-center gap-1 rounded text-xs font-semibold outline-none focus-visible:ring-2 max-md:min-h-11"
                >
                    {open ? <ChevronUp className="size-3.5" aria-hidden /> : <ChevronDown className="size-3.5" aria-hidden />}
                    {open ? 'Show fewer' : `Show all ${items.length}`}
                    <span className="sr-only"> {label}</span>
                </button>
            )}
        </div>
    );
}
