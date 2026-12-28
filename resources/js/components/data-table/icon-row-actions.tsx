import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Ellipsis, type LucideIcon } from 'lucide-react';

export interface IconRowAction {
    label: string;
    icon: LucideIcon;
    href?: string;
    onSelect?: () => void;
    /** Shown as an icon button in the row. Everything else goes into the "More" menu. */
    primary?: boolean;
    /** Destructive actions go last in the More menu, in destructive colour, and should open a ConfirmDialog. */
    destructive?: boolean;
}

const touch = 'max-md:size-11';

/**
 * Row actions as icon buttons with tooltips (View, Edit), plus a "More" menu for the rest.
 * Every icon button carries an aria-label, so it is never icon-only for assistive tech.
 */
export function IconRowActions({ actions, label }: { actions: IconRowAction[]; label: string }) {
    const inline = actions.filter((a) => a.primary && !a.destructive);
    const menu = actions.filter((a) => !inline.includes(a)).sort((a, b) => Number(!!a.destructive) - Number(!!b.destructive));
    if (actions.length === 0) return null;

    return (
        <TooltipProvider delayDuration={200}>
            <div className="flex items-center justify-end gap-1" role="group" aria-label={`Actions: ${label}`}>
                {inline.map((a) => (
                    <Tooltip key={a.label}>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className={cn('text-muted-foreground hover:text-foreground size-8', touch)}
                                asChild={!!a.href}
                                onClick={a.onSelect}
                                aria-label={`${a.label}: ${label}`}
                            >
                                {a.href ? (
                                    <Link href={a.href} aria-label={`${a.label}: ${label}`}>
                                        <a.icon aria-hidden />
                                    </Link>
                                ) : (
                                    <a.icon aria-hidden />
                                )}
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>{a.label}</TooltipContent>
                    </Tooltip>
                ))}
                {menu.length > 0 && (
                    <DropdownMenu>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className={cn('text-muted-foreground hover:text-foreground size-8', touch)}
                                        aria-label={`More actions: ${label}`}
                                    >
                                        <Ellipsis aria-hidden />
                                    </Button>
                                </DropdownMenuTrigger>
                            </TooltipTrigger>
                            <TooltipContent>More</TooltipContent>
                        </Tooltip>
                        <DropdownMenuContent align="end" className="min-w-44">
                            {menu.map((a, i) => (
                                <div key={a.label}>
                                    {a.destructive && (i === 0 || !menu[i - 1].destructive) && <DropdownMenuSeparator />}
                                    <DropdownMenuItem
                                        asChild={!!a.href}
                                        onSelect={a.onSelect}
                                        className={cn('min-h-11 gap-2 md:min-h-8', a.destructive && 'text-destructive focus:text-destructive')}
                                    >
                                        {a.href ? (
                                            <Link href={a.href}>
                                                <a.icon aria-hidden /> {a.label}
                                            </Link>
                                        ) : (
                                            <>
                                                <a.icon aria-hidden /> {a.label}
                                            </>
                                        )}
                                    </DropdownMenuItem>
                                </div>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
        </TooltipProvider>
    );
}
