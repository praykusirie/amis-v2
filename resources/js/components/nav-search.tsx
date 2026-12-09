import { CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { type AppNavGroup, type AppNavItem } from '@/lib/filter-nav';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import * as React from 'react';

interface FlatItem {
    title: string;
    routeName: string;
    groupTitle: string;
    icon: AppNavItem['icon'];
    keywords: string[];
}

function flattenGroups(groups: AppNavGroup[]): FlatItem[] {
    const items: FlatItem[] = [];
    for (const group of groups) {
        for (const item of group.items) {
            if (item.routeName) {
                items.push({
                    title: item.title,
                    routeName: item.routeName,
                    groupTitle: group.title,
                    icon: item.icon,
                    keywords: item.keywords ?? [],
                });
            }
            for (const child of item.children ?? []) {
                if (child.routeName) {
                    items.push({
                        title: child.title,
                        routeName: child.routeName,
                        groupTitle: item.title,
                        icon: child.icon,
                        keywords: child.keywords ?? [],
                    });
                }
            }
        }
    }
    return items;
}

interface NavSearchProps {
    groups: AppNavGroup[];
    /** Whether the sidebar is currently in icon-only collapsed state. */
    collapsed?: boolean;
}

export function NavSearch({ groups, collapsed = false }: NavSearchProps) {
    const [open, setOpen] = React.useState(false);
    const items = React.useMemo(() => flattenGroups(groups), [groups]);

    React.useEffect(() => {
        function handleKey(e: KeyboardEvent) {
            if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
                e.preventDefault();
                setOpen((v) => !v);
            }
        }
        document.addEventListener('keydown', handleKey);
        return () => document.removeEventListener('keydown', handleKey);
    }, []);

    function navigate(routeName: string) {
        setOpen(false);
        router.visit(route(routeName));
    }

    // cmdk matches against the item's `value` prop (title + keywords joined).
    return (
        <>
            {collapsed ? (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    aria-label="Search menu (Ctrl+K)"
                    className="hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-sidebar-ring flex h-8 w-8 items-center justify-center rounded-md focus-visible:ring-2 focus-visible:outline-none"
                >
                    <Search className="h-4 w-4" aria-hidden="true" />
                </button>
            ) : (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="border-sidebar-border bg-sidebar text-sidebar-foreground/60 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-sidebar-ring flex h-9 w-full items-center gap-2 rounded-md border px-3 text-sm focus-visible:ring-2 focus-visible:outline-none"
                    aria-label="Search menu"
                >
                    <Search className="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span className="flex-1 text-left">Search menu</span>
                    <kbd className="bg-muted text-muted-foreground pointer-events-none hidden items-center gap-0.5 rounded border px-1.5 font-mono text-[10px] font-medium opacity-100 select-none sm:flex">
                        <span className="text-xs">⌘</span>K
                    </kbd>
                </button>
            )}

            <CommandDialog open={open} onOpenChange={setOpen}>
                <CommandInput placeholder="Search menu…" />
                <CommandList>
                    <CommandEmpty>No results found.</CommandEmpty>
                    <CommandGroup heading="Navigation">
                        {items.map((item) => (
                            <CommandItem
                                key={item.routeName}
                                value={[item.title, item.groupTitle, ...item.keywords].join(' ')}
                                onSelect={() => navigate(item.routeName)}
                            >
                                <item.icon aria-hidden="true" />
                                <span>{item.title}</span>
                                <span className="text-muted-foreground ml-auto text-xs">{item.groupTitle}</span>
                            </CommandItem>
                        ))}
                    </CommandGroup>
                </CommandList>
            </CommandDialog>
        </>
    );
}
