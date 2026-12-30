import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { type PortalSwitcherChild } from '@/types/portal';
import { Link } from '@inertiajs/react';
import { ChevronsUpDown, Users } from 'lucide-react';

interface Props {
    items: PortalSwitcherChild[];
    currentId?: number;
    /** The tab to keep when the child changes. */
    tab: '' | 'report-cards' | 'results';
}

/** One parent, many children: the selected child lives in the URL, so a switch is a plain link. */
export function ChildSwitcher({ items, currentId, tab }: Props) {
    const current = items.find((c) => c.id === currentId);
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className="min-h-11 max-w-[60vw] justify-between gap-2" aria-label="Choose a child">
                    <Users aria-hidden />
                    <span className="truncate">{current?.name ?? 'All children'}</span>
                    <ChevronsUpDown aria-hidden className="text-muted-foreground" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="min-w-56">
                <DropdownMenuLabel>Your children</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild className="min-h-11">
                    <Link href="/portal">All children</Link>
                </DropdownMenuItem>
                {items.map((c) => (
                    <DropdownMenuItem key={c.id} asChild className="min-h-11">
                        <Link href={`/portal/children/${c.id}${tab ? `/${tab}` : ''}`} aria-current={c.id === currentId ? 'true' : undefined}>
                            {c.name}
                        </Link>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
