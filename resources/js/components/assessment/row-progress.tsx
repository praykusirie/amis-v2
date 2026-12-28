interface Props {
    filled: number;
    total: number;
}

/** "3 of 4" with a thin bar, under a student's name. The text carries the meaning; the bar only shows it. */
export function RowProgress({ filled, total }: Props) {
    const pct = total === 0 ? 0 : Math.round((filled / total) * 100);

    return (
        <span className="mt-1 flex items-center gap-2">
            <span aria-hidden className="bg-muted block h-1.5 w-16 overflow-hidden rounded-full">
                <span className="bg-primary block h-full rounded-full" style={{ width: `${pct}%` }} />
            </span>
            <span className="text-muted-foreground text-xs tabular-nums">
                {filled} of {total}
            </span>
        </span>
    );
}
