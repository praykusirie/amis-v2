import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type AppNavGroup } from '@/lib/filter-nav';
import { Link } from '@inertiajs/react';

export function NavMain({ groups = [] }: { groups: AppNavGroup[] }) {
    return (
        <>
            {groups.map((group) => (
                <SidebarGroup key={group.title} className="px-2 py-0">
                    <SidebarGroupLabel>{group.title}</SidebarGroupLabel>
                    <SidebarMenu>
                        {group.items.map((item) => (
                            <SidebarMenuItem key={item.routeName}>
                                <SidebarMenuButton asChild isActive={route().current(item.routeName)}>
                                    <Link href={route(item.routeName)} prefetch>
                                        <item.icon aria-hidden="true" />
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
