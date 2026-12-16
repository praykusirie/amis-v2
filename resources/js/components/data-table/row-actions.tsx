import { Button } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';

export interface RowAction {
    label: string;
    href?: string;
    onSelect?: () => void;
    /** Destructive actions go last, in destructive colour, and should open a ConfirmDialog. */
    destructive?: boolean;
}

const touch = 'max-md:h-11';

/** One action: a button. Two: a ButtonGroup. Three or more: a "More" menu with destructive last after a separator. */
export function RowActions({ actions, label }: { actions: RowAction[]; label: string }) {
    const list = [...actions].sort((a, b) => Number(!!a.destructive) - Number(!!b.destructive));
    if (list.length === 0) return null;

    const button = (a: RowAction) => (
        <Button
            key={a.label}
            variant="outline"
            size="sm"
            className={cn(touch, a.destructive && 'text-destructive')}
            asChild={!!a.href}
            onClick={a.onSelect}
        >
            {a.href ? <Link href={a.href}>{a.label}</Link> : a.label}
        </Button>
    );

    if (list.length === 1) return button(list[0]);
    if (list.length === 2) {
        return (
            <ButtonGroup role="group" aria-label={label}>
                {list.map(button)}
            </ButtonGroup>
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm" className={touch} aria-label={`More actions: ${label}`}>
                    <Ellipsis aria-hidden /> More
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {list.map((a, i) => (
                    <div key={a.label}>
                        {a.destructive && (i === 0 || !list[i - 1].destructive) && <DropdownMenuSeparator />}
                        <DropdownMenuItem
                            asChild={!!a.href}
                            onSelect={a.onSelect}
                            className={cn('min-h-11 md:min-h-8', a.destructive && 'text-destructive focus:text-destructive')}
                        >
                            {a.href ? <Link href={a.href}>{a.label}</Link> : a.label}
                        </DropdownMenuItem>
                    </div>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
