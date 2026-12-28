import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { LayoutGrid, List } from 'lucide-react';

export type ListView = 'table' | 'cards';

export function ViewToggle({ value, onChange }: { value: ListView; onChange: (v: ListView) => void }) {
    return (
        <ToggleGroup type="single" variant="outline" value={value} onValueChange={(v) => v && onChange(v as ListView)} aria-label="List layout">
            <ToggleGroupItem value="table" aria-label="Table view" className="max-md:size-11">
                <List className="size-4" aria-hidden />
            </ToggleGroupItem>
            <ToggleGroupItem value="cards" aria-label="Card view" className="max-md:size-11">
                <LayoutGrid className="size-4" aria-hidden />
            </ToggleGroupItem>
        </ToggleGroup>
    );
}
