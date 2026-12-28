interface Props {
    /** 0 to 100, from real data. */
    value: number;
    label: string;
    size?: number;
}

/** Circular progress (profile header style). Number in the middle, label under it. No chart package needed. */
export function ProgressRing({ value, label, size = 72 }: Props) {
    const v = Math.max(0, Math.min(100, value));
    const stroke = 7;
    const r = (size - stroke) / 2;
    const c = 2 * Math.PI * r;
    return (
        <figure className="flex flex-col items-center gap-1" role="img" aria-label={`${label}: ${Math.round(v)} percent`}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden>
                <circle cx={size / 2} cy={size / 2} r={r} fill="none" strokeWidth={stroke} className="stroke-muted" />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={r}
                    fill="none"
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={c}
                    strokeDashoffset={c * (1 - v / 100)}
                    transform={`rotate(-90 ${size / 2} ${size / 2})`}
                    className="stroke-primary"
                />
                <text x="50%" y="50%" dominantBaseline="central" textAnchor="middle" className="fill-foreground text-sm font-bold">
                    {Math.round(v)}%
                </text>
            </svg>
            <figcaption className="text-muted-foreground text-xs">{label}</figcaption>
        </figure>
    );
}
