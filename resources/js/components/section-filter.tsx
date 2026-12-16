import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { type Section } from '@/types';

/** "all" is the sentinel for no filter: Radix Select rejects an empty-string item value. */
export function SectionFilter({
    sections,
    value,
    onChange,
}: {
    sections: Pick<Section, 'id' | 'name'>[];
    value: string | number | null | undefined;
    onChange: (sectionId: string | undefined) => void;
}) {
    return (
        <Select value={value ? String(value) : 'all'} onValueChange={(v) => onChange(v === 'all' ? undefined : v)}>
            <SelectTrigger className="w-full sm:w-56" aria-label="Filter by section">
                <SelectValue placeholder="All sections" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all">All sections</SelectItem>
                {sections.map((s) => (
                    <SelectItem key={s.id} value={String(s.id)}>
                        {s.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
