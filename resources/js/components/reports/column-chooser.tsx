import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { type ReportColumn } from '@/types/reports';
import { Columns3 } from 'lucide-react';

/** Choose which columns show and export. At least one stays on. Personal columns are labelled. */
export function ColumnChooser({ columns, onChange }: { columns: ReportColumn[]; onChange: (keys: string[]) => void }) {
    const visible = columns.filter((c) => c.visible).map((c) => c.key);
    const toggle = (key: string, on: boolean) => {
        const next = columns.filter((c) => (c.key === key ? on : c.visible)).map((c) => c.key);
        if (next.length > 0) onChange(next);
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className="max-md:h-11">
                    <Columns3 className="size-4" aria-hidden />
                    Columns ({visible.length})
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="max-h-80 overflow-y-auto">
                <DropdownMenuLabel>Show columns</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {columns.map((c) => (
                    <DropdownMenuCheckboxItem
                        key={c.key}
                        checked={c.visible}
                        disabled={c.visible && visible.length === 1}
                        onSelect={(e) => e.preventDefault()}
                        onCheckedChange={(on) => toggle(c.key, on === true)}
                    >
                        {c.label}
                        {c.sensitivity !== 'standard' && <span className="text-muted-foreground ml-2 text-xs">personal</span>}
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
