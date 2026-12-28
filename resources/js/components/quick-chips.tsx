import { cn } from '@/lib/utils';

export interface QuickChip {
    key: string;
    label: string;
    /** Real count from the database; leave out when unknown. */
    count?: number;
}

interface Props {
    chips: QuickChip[];
    /** Key of the selected chip. */
    value: string;
    onChange: (key: string) => void;
    label?: string;
}

/** "Quick:" row of filter chips with counts. Selected chip is a pale brand tint, never colour alone (aria-pressed). */
export function QuickChips({ chips, value, onChange, label = 'Quick filters' }: Props) {
    return (
        <div role="group" aria-label={label} className="flex flex-wrap items-center gap-2">
            <span className="text-muted-foreground mr-1 text-xs font-semibold tracking-wide uppercase" aria-hidden>
                Quick
            </span>
            {chips.map((c) => {
                const on = c.key === value;
                return (
                    <button
                        key={c.key}
                        type="button"
                        aria-pressed={on}
                        onClick={() => onChange(c.key)}
                        className={cn(
                            'focus-visible:ring-ring inline-flex min-h-8 items-center gap-2 rounded-full border px-3 text-sm transition-colors outline-none focus-visible:ring-2 max-md:min-h-11',
                            on ? 'border-primary/40 bg-primary/10 text-primary font-semibold' : 'bg-card hover:bg-muted',
                        )}
                    >
                        {c.label}
                        {c.count !== undefined && (
                            <span className="bg-muted text-muted-foreground rounded-full px-2 text-xs tabular-nums">{c.count}</span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
