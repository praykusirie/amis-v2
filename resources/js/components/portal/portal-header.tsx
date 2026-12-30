import { Breadcrumbs } from '@/components/breadcrumbs';
import { CurrentTermChip } from '@/components/current-term-chip';
import { ChildSwitcher } from '@/components/portal/child-switcher';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type PortalSwitcherChild, type PortalTab } from '@/types/portal';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, LogOut, Settings, ShieldCheck, User as UserIcon } from 'lucide-react';

interface Props {
    switcher: PortalSwitcherChild[];
    childId?: number;
    tab: PortalTab;
    crumbs: BreadcrumbItem[];
}

/** Top bar: menu button, breadcrumb, read-only term, child switcher and the account menu (Settings, Sessions, Sign out). No global search. */
export function PortalHeader({ switcher, childId, tab, crumbs }: Props) {
    const { auth } = usePage<SharedData>().props;

    return (
        <header className="border-sidebar-border bg-card sticky top-0 z-30 flex h-16 shrink-0 items-center gap-2 rounded-t-xl border-b px-4">
            <SidebarTrigger className="-ml-1 size-11" />
            <div className="hidden min-w-0 md:block">
                <Breadcrumbs breadcrumbs={crumbs} />
            </div>
            <div className="ml-auto flex min-w-0 items-center gap-2">
                <div className="hidden md:block">
                    <CurrentTermChip />
                </div>
                <ChildSwitcher items={switcher} currentId={childId} tab={tab} />
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" className="size-11" aria-label="Your account">
                            <UserIcon aria-hidden />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="min-w-52">
                        <p className="text-muted-foreground truncate px-2 py-1.5 text-sm">{auth.user.name}</p>
                        <DropdownMenuItem asChild className="min-h-11">
                            <Link href="/settings/profile">
                                <Settings aria-hidden /> Settings
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild className="min-h-11">
                            <Link href="/settings/sessions">
                                <ShieldCheck aria-hidden /> Sessions
                            </Link>
                        </DropdownMenuItem>
                        {auth.portal_only !== true && (
                            <DropdownMenuItem asChild className="min-h-11">
                                <Link href="/dashboard">
                                    <ArrowLeft aria-hidden /> Back to staff app
                                </Link>
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild className="min-h-11">
                            <Link method="post" href="/logout" as="button" className="w-full">
                                <LogOut aria-hidden /> Sign out
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
