/** Plain text with bullets: lines that start with "*" or "-" become list items. React escapes everything, there is no HTML. */
export function PlanningText({ value }: { value: string | null }) {
    if (!value) return <span className="text-muted-foreground">-</span>;
    const lines = value.split('\n').filter((l) => l.trim() !== '');
    return (
        <div className="space-y-1 text-sm">
            {lines.map((line, i) => {
                const bullet = /^\s*[*-]\s+/.test(line);
                return bullet ? (
                    <p key={i} className="flex gap-2">
                        <span aria-hidden>•</span>
                        <span>{line.replace(/^\s*[*-]\s+/, '')}</span>
                    </p>
                ) : (
                    <p key={i}>{line}</p>
                );
            })}
        </div>
    );
}
