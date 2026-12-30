import AppLogo from '@/components/app-logo';
import { NavIcon } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { PORTAL_MAIN, PORTAL_MORE, type PortalMenuItem } from '@/config/portal-menu';
import { type SharedData } from '@/types';
import { type PortalTab } from '@/types/portal';
import { Link, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';

interface Props {
    childId?: number;
    tab: PortalTab;
}

/** The parent sidebar: the fixed portal menu, no search, no staff entries. On a phone it is the drawer. */
export function PortalSidebar({ childId, tab }: Props) {
    const { portalSchool } = usePage<SharedData>().props;
    const { isMobile, setOpenMobile } = useSidebar();
    const closeDrawer = () => {
        if (isMobile) setOpenMobile(false);
    };

    const item = (m: PortalMenuItem) => (
        <SidebarMenuItem key={m.key || 'overview'}>
            <SidebarMenuButton asChild isActive={m.key === tab} tooltip={m.label} className="min-h-11">
                <Link href={route(m.routeName, childId)} onClick={closeDrawer} aria-current={m.key === tab ? 'page' : undefined}>
                    <NavIcon icon={m.icon} />
                    <span>{m.label}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <Link href={route('portal.home')} aria-label="Parent portal home" className="flex flex-col gap-1">
                    <AppLogo />
                    {portalSchool && <span className="text-muted-foreground px-1 text-xs group-data-[collapsible=icon]:hidden">{portalSchool}</span>}
                </Link>
            </SidebarHeader>
            <SidebarContent>
                <SidebarGroup>
                    <SidebarMenu aria-label="Parent portal">
                        {childId === undefined ? (
                            <SidebarMenuItem>
                                <SidebarMenuButton asChild isActive tooltip="All children" className="min-h-11">
                                    <Link href={route('portal.home')} onClick={closeDrawer} aria-current="page">
                                        <NavIcon icon={Users} />
                                        <span>All children</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ) : (
                            <>
                                {PORTAL_MAIN.map(item)}
                                <SidebarSeparator className="my-1" />
                                {PORTAL_MORE.map(item)}
                            </>
                        )}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>
        </Sidebar>
    );
}
