import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import { type AppNavGroup, type AppNavItem } from '@/lib/filter-nav';
import { Link } from '@inertiajs/react';
import { ChevronRight, type LucideIcon } from 'lucide-react';
import * as React from 'react';

const STORAGE_KEY = 'sidebar-open-groups';

function readStoredGroups(): Record<string, boolean> {
    try {
        return JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}');
    } catch {
        return {};
    }
}

/** Icon in a small rounded tile: visible at rest; red icon (tile fades into the tinted row) when its page is active. */
export function NavIcon({ icon: Icon }: { icon: LucideIcon }) {
    return (
        <span
            aria-hidden="true"
            className="bg-muted text-foreground/80 [[data-active=true]>&]:text-primary peer-data-[active=true]/menu-button:text-primary flex size-7 shrink-0 items-center justify-center rounded-lg group-data-[collapsible=icon]:bg-transparent peer-data-[active=true]/menu-button:bg-transparent [[data-active=true]>&]:bg-transparent"
        >
            <Icon className="size-4" />
        </span>
    );
}

/** Classes shared by every top-level menu button: a full 40 px centered box when the menu is folded, tinted when active. */
const MENU_BUTTON_CLASS =
    'data-[active=true]:bg-primary/10 data-[active=true]:text-primary group-data-[collapsible=icon]:size-10! group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:gap-0 group-data-[collapsible=icon]:p-0! group-data-[collapsible=icon]:[&>span:not(:first-child)]:hidden group-data-[collapsible=icon]:[&>svg]:hidden';

/** The 3 px red bar on the sidebar edge beside the current page (outside the button, so its rounded edge cannot cut it). */
function ActiveBar({ active }: { active: boolean }) {
    if (!active) return null;
    return (
        <span
            aria-hidden="true"
            className="bg-primary pointer-events-none absolute top-1.5 -left-2 h-5 w-[3px] rounded-r-full group-data-[collapsible=icon]:top-2.5"
        />
    );
}

/**
 * Picking a page folds the menu away so the page gets the full width (the phone drawer closes too).
 * The top-bar button, or Ctrl/Cmd+B, brings it back.
 */
function useFoldMenuOnPick(): () => void {
    const { isMobile, setOpen, setOpenMobile } = useSidebar();
    return React.useCallback(() => {
        if (isMobile) {
            setOpenMobile(false);
        } else {
            setOpen(false);
        }
    }, [isMobile, setOpen, setOpenMobile]);
}

function isItemActive(item: AppNavItem): boolean {
    if (item.routeName && route().current(item.routeName)) return true;
    return (item.children ?? []).some(isItemActive);
}

function NavLeafItem({ item, inSubMenu = false }: { item: AppNavItem; inSubMenu?: boolean }) {
    const active = item.routeName ? route().current(item.routeName) : false;
    const foldMenu = useFoldMenuOnPick();

    if (inSubMenu) {
        return (
            <SidebarMenuSubItem key={item.routeName}>
                <SidebarMenuSubButton asChild isActive={active}>
                    <Link href={route(item.routeName)} prefetch onClick={foldMenu}>
                        <item.icon aria-hidden="true" />
                        <span>{item.title}</span>
                    </Link>
                </SidebarMenuSubButton>
            </SidebarMenuSubItem>
        );
    }

    return (
        <SidebarMenuItem key={item.routeName}>
            <ActiveBar active={active} />
            <SidebarMenuButton asChild isActive={active} tooltip={item.title} className={MENU_BUTTON_CLASS}>
                <Link href={route(item.routeName)} prefetch onClick={foldMenu} aria-current={active ? 'page' : undefined}>
                    <NavIcon icon={item.icon} />
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

function NavParentItem({ item }: { item: AppNavItem }) {
    const active = isItemActive(item);
    const [open, setOpen] = React.useState(active);
    const { state, isMobile, setOpen: setSidebarOpen } = useSidebar();

    return (
        <SidebarMenuItem>
            <ActiveBar active={active} />
            <Collapsible open={open} onOpenChange={setOpen} className="group/collapsible">
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                        tooltip={item.title}
                        isActive={active}
                        className={MENU_BUTTON_CLASS}
                        onClick={() => {
                            // In the narrow rail the sub-pages are hidden, so a click on the parent opens the menu.
                            if (state === 'collapsed' && !isMobile) setSidebarOpen(true);
                        }}
                    >
                        <NavIcon icon={item.icon} />
                        <span>{item.title}</span>
                        <ChevronRight
                            className="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90 motion-reduce:transition-none"
                            aria-hidden="true"
                        />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <SidebarMenuSub>
                        {(item.children ?? []).map((child) => (
                            <NavLeafItem key={child.routeName} item={child} inSubMenu />
                        ))}
                    </SidebarMenuSub>
                </CollapsibleContent>
            </Collapsible>
        </SidebarMenuItem>
    );
}

function NavGroup({ group }: { group: AppNavGroup }) {
    const { state } = useSidebar();
    const hasActive = group.items.some(isItemActive);

    const [open, setOpen] = React.useState(() => {
        if (group.collapsible === false) return true;
        const stored = readStoredGroups();
        // Default open; if user has explicitly closed it and active page isn't here, respect that.
        return stored[group.title] !== false || hasActive;
    });

    // Always open the group that contains the active page.
    React.useEffect(() => {
        if (hasActive && !open) {
            setOpen(true);
        }
    }, [hasActive]); // eslint-disable-line react-hooks/exhaustive-deps

    function handleOpenChange(next: boolean) {
        setOpen(next);
        try {
            const stored = readStoredGroups();
            stored[group.title] = next;
            localStorage.setItem(STORAGE_KEY, JSON.stringify(stored));
        } catch {
            // localStorage unavailable — ignore
        }
    }

    if (group.collapsible === false) {
        return (
            <SidebarGroup className="px-2 py-0">
                <SidebarGroupLabel>{group.title}</SidebarGroupLabel>
                <SidebarMenu>
                    {group.items.map((item) =>
                        item.children?.length ? (
                            <NavParentItem key={item.routeName ?? item.title} item={item} />
                        ) : (
                            <NavLeafItem key={item.routeName} item={item} />
                        ),
                    )}
                </SidebarMenu>
            </SidebarGroup>
        );
    }

    return (
        <Collapsible open={open || state === 'collapsed'} onOpenChange={handleOpenChange} className="group/group-collapsible">
            <SidebarGroup className="px-2 py-0">
                <SidebarGroupLabel asChild>
                    <CollapsibleTrigger className="hover:text-sidebar-accent-foreground flex w-full items-center justify-between [&[data-state=open]>svg]:rotate-90">
                        {group.title}
                        <ChevronRight
                            className="ml-auto h-4 w-4 transition-transform duration-200 motion-reduce:transition-none"
                            aria-hidden="true"
                        />
                    </CollapsibleTrigger>
                </SidebarGroupLabel>
                <CollapsibleContent>
                    <SidebarMenu>
                        {group.items.map((item) =>
                            item.children?.length ? (
                                <NavParentItem key={item.routeName ?? item.title} item={item} />
                            ) : (
                                <NavLeafItem key={item.routeName} item={item} />
                            ),
                        )}
                    </SidebarMenu>
                </CollapsibleContent>
            </SidebarGroup>
        </Collapsible>
    );
}

export function NavMain({ groups = [] }: { groups: AppNavGroup[] }) {
    return (
        <TooltipProvider delayDuration={0}>
            {groups.map((group) => (
                <NavGroup key={group.title} group={group} />
            ))}
        </TooltipProvider>
    );
}
