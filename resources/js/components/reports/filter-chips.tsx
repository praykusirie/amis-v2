import { Button } from '@/components/ui/button';
import { type ReportFilter } from '@/types/reports';
import { X } from 'lucide-react';

/** One removable chip per filter the person set; defaults that were never changed show no chip. */
export function FilterChips({
    filters,
    explicit,
    onRemove,
}: {
    filters: ReportFilter[];
    explicit: Record<string, string>;
    onRemove: (key: string) => void;
}) {
    const chips = filters.filter((f) => explicit[f.key] !== undefined && explicit[f.key] !== '');
    if (chips.length === 0) return null;
    const labelOf = (f: ReportFilter) =>
        f.kind === 'text' ? `“${explicit[f.key]}”` : (f.options.find((o) => o.value === explicit[f.key])?.label ?? explicit[f.key]);

    return (
        <ul aria-label="Active filters" className="mb-3 flex flex-wrap gap-2">
            {chips.map((f) => (
                <li key={f.key} className="bg-muted inline-flex items-center gap-1 rounded-full border py-0.5 pr-1 pl-3 text-sm">
                    <span>
                        <span className="text-muted-foreground">{f.label}:</span> {labelOf(f)}
                    </span>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-7 rounded-full"
                        aria-label={`Remove filter ${f.label}`}
                        onClick={() => onRemove(f.key)}
                    >
                        <X className="size-3.5" aria-hidden />
                    </Button>
                </li>
            ))}
        </ul>
    );
}
