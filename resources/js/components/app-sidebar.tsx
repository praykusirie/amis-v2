import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { NavMain } from '@/components/nav-main';
import { NavSearch } from '@/components/nav-search';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { navigation } from '@/config/navigation';
import { useSidebarScroll } from '@/hooks/use-sidebar-scroll';
import { filterNav } from '@/lib/filter-nav';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { auth, navigation: serverNavigation } = usePage<SharedData>().props;
    const { state } = useSidebar();
    const groups = filterNav(navigation, auth.abilities, auth.is_guardian === true, serverNavigation?.denied ?? []);
    const collapsed = state === 'collapsed';
    const scrollRef = useSidebarScroll();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <Link
                            href={route('dashboard')}
                            prefetch
                            aria-label="Go to dashboard"
                            className="flex items-center group-data-[collapsible=icon]:justify-center"
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuItem>
                </SidebarMenu>
                <div className="px-2 pt-1 group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
                    <NavSearch groups={groups} collapsed={collapsed} />
                </div>
            </SidebarHeader>

            <SidebarContent ref={scrollRef}>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <div className="flex items-center justify-end px-2 py-1 group-data-[collapsible=icon]:justify-center">
                    <AppearanceToggleDropdown />
                </div>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
