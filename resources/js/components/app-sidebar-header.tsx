import { Breadcrumbs } from '@/components/breadcrumbs';
import { useBreadcrumbs } from '@/components/breadcrumbs-context';
import { CurrentTermChip } from '@/components/current-term-chip';
import { GlobalSearch } from '@/components/global-search';
import { SidebarTrigger } from '@/components/ui/sidebar';

export function AppSidebarHeader() {
    const { breadcrumbs, inline } = useBreadcrumbs();
    return (
        <header className="border-sidebar-border bg-card flex h-16 shrink-0 items-center gap-2 border-b px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                {!inline && <Breadcrumbs breadcrumbs={breadcrumbs} />}
            </div>
            <div className="ml-auto flex min-w-0 items-center gap-2">
                <GlobalSearch />
                <CurrentTermChip />
            </div>
        </header>
    );
}
