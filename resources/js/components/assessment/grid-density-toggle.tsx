import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { type GridDensity } from '@/lib/grid-density';

/** Comfortable or Compact rows. Hidden on phones: touch targets stay at 44 px there. */
export function GridDensityToggle({ value, onChange }: { value: GridDensity; onChange: (next: GridDensity) => void }) {
    return (
        <ToggleGroup
            type="single"
            variant="outline"
            value={value}
            onValueChange={(v) => v && onChange(v as GridDensity)}
            aria-label="Row density"
            className="max-md:hidden"
        >
            <ToggleGroupItem value="comfortable" className="px-3">
                Comfortable
            </ToggleGroupItem>
            <ToggleGroupItem value="compact" className="px-3">
                Compact
            </ToggleGroupItem>
        </ToggleGroup>
    );
}
