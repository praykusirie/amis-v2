import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { CurrentTermChip } from '@/components/current-term-chip';
import { PortalHeader } from '@/components/portal/portal-header';
import { PortalSidebar } from '@/components/portal/portal-sidebar';
import { PORTAL_MAIN, PORTAL_MORE } from '@/config/portal-menu';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type PortalSwitcherChild, type PortalTab } from '@/types/portal';
import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Props {
    children: ReactNode;
    switcher: PortalSwitcherChild[];
    /** The selected child; absent on the family overview. */
    childId?: number;
    tab?: PortalTab;
}

/**
 * The parent portal frame, in the staff app's look (white sidebar with icon tiles, top bar with breadcrumb, flat cards) but with its own fixed menu:
 * no global search, no staff navigation, no role-based items. Phone: the sidebar is the drawer and a 5-target bottom bar stays.
 */
export default function PortalLayout({ children, switcher, childId, tab = '' }: Props) {
    const child = switcher.find((c) => c.id === childId);
    const page = [...PORTAL_MAIN, ...PORTAL_MORE].find((m) => m.key === tab);
    const crumbs: BreadcrumbItem[] = [{ title: 'Parent portal', href: '/portal' }];
    if (child) {
        crumbs.push({ title: child.name, href: `/portal/children/${child.id}` });
        if (page && tab !== '') crumbs.push({ title: page.label, href: '#' });
    }

    return (
        <AppShell variant="sidebar">
            <a
                href="#main-content"
                className="focus:bg-primary focus:text-primary-foreground sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:px-3 focus:py-2 focus:outline-none"
            >
                Skip to content
            </a>
            <PortalSidebar childId={childId} tab={tab} />
            <AppContent variant="sidebar">
                <PortalHeader switcher={switcher} childId={childId} tab={tab} crumbs={crumbs} />
                <div className="mx-auto w-full max-w-5xl px-4 py-6 pb-24 md:pb-8">
                    <div className="mb-3 md:hidden">
                        <CurrentTermChip />
                    </div>
                    {children}
                </div>
            </AppContent>

            {childId !== undefined && (
                <nav aria-label="Child sections" className="bg-card fixed inset-x-0 bottom-0 z-30 flex justify-around border-t md:hidden">
                    {PORTAL_MAIN.map((t) => (
                        <Link
                            key={t.label}
                            href={route(t.routeName, childId)}
                            className={cn(
                                'focus-visible:ring-ring flex min-h-14 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 px-0.5 text-xs font-medium focus-visible:ring-2 focus-visible:ring-offset-2',
                                t.key === tab ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:text-foreground',
                            )}
                            aria-current={t.key === tab ? 'page' : undefined}
                        >
                            <t.icon aria-hidden className="size-5" /> {t.short}
                        </Link>
                    ))}
                </nav>
            )}
        </AppShell>
    );
}
