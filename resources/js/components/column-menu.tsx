import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Columns3 } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface ColumnOption {
    id: string;
    label: string;
}

/** Which columns are shown, remembered in this browser under `storageKey`. Returns the shown ids and the menu. */
export function useColumnVisibility(storageKey: string, options: ColumnOption[]) {
    const all = options.map((o) => o.id);
    const [shown, setShown] = useState<string[]>(all);

    useEffect(() => {
        try {
            const saved = JSON.parse(localStorage.getItem(storageKey) ?? 'null');
            if (Array.isArray(saved)) setShown(saved.filter((id: string) => all.includes(id)));
        } catch {
            // storage unavailable: keep every column
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps -- read once on mount
    }, []);

    const toggle = (id: string, on: boolean) => {
        const next = on ? [...shown, id] : shown.filter((x) => x !== id);
        setShown(next);
        try {
            localStorage.setItem(storageKey, JSON.stringify(next));
        } catch {
            // ignore
        }
    };

    return { shown, toggle };
}

export function ColumnMenu({ options, shown, onToggle }: { options: ColumnOption[]; shown: string[]; onToggle: (id: string, on: boolean) => void }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className="max-md:h-11">
                    <Columns3 className="size-4" aria-hidden />
                    Columns
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuLabel>Show columns</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {options.map((o) => (
                    <DropdownMenuCheckboxItem
                        key={o.id}
                        checked={shown.includes(o.id)}
                        onCheckedChange={(on) => onToggle(o.id, !!on)}
                        onSelect={(e) => e.preventDefault()}
                    >
                        {o.label}
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
